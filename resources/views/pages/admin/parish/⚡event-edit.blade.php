<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Models\ImageFolder;
use App\Models\ParishEvent;
use App\Models\Society;
use App\Models\Video;
use App\Services\ActivityLogService;
use App\Services\ParishEventService;
use App\Traits\WithRecordEditor;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Write or edit one parish event.
 *
 * An event is a run of days at usual hours - 12 to 14 October, 17:00 to 19:00 -
 * and any day that keeps other hours, or does not run at all, is set below the
 * dates. Only those days are stored; see ParishEventService::save().
 */
new class extends Component
{
    use WithRecordEditor;

    public ?ParishEvent $event = null;

    /**
     * The exception days, keyed by date so a day keeps its row when the range
     * around it changes.
     *
     * @var array<string, array{event_date: string, start_time: ?string, end_time: ?string, is_skipped: bool}>
     */
    public array $days = [];

    /**
     * Whether the day-by-day list is open. Opens by itself for an event that
     * already has a day that differs.
     */
    public bool $varies = false;

    /**
     * A range this long is a season, not an event; the day list is not drawn
     * for it, though the dates still save.
     */
    private const MAX_LISTED_DAYS = 31;

    public function mount(): void
    {
        $this->loadEditor('parish.events', $this->event?->load('days'));

        if ($this->event) {
            $this->days = collect(app(ParishEventService::class)->formDays($this->event))->keyBy('event_date')->all();
            $this->varies = $this->days !== [];

            if ($this->varies) {
                $this->syncDayRows();
            }
        }

        kSetSiteTitle('parish', 'events', $this->event ? 'edit event' : 'new event');
    }

    protected function editorModel(): string
    {
        return ParishEvent::class;
    }

    protected function editorSubject(): string
    {
        return 'event';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.events', 'create' => 'admin.parish.events.create', 'edit' => 'admin.parish.events.edit'];
    }

    protected function editorDefaults(): array
    {
        return app(ParishEventService::class)->formDefaults();
    }

    protected function editorRules(): array
    {
        return app(ParishEventService::class)->formRules(isNew: ! $this->event);
    }

    protected function rules(): array
    {
        $rules = collect($this->editorRules())->mapWithKeys(fn ($rule, $key) => ["form.{$key}" => $rule])->all();

        return [...$rules, ...app(ParishEventService::class)->dayRules()];
    }

    protected function validationAttributes(): array
    {
        return [
            'form.starts_on' => 'first day', 'form.ends_on' => 'last day',
            'form.start_time' => 'start time', 'form.end_time' => 'end time',
        ];
    }

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->orderBy('name')->get(['id', 'name']),
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
    }

    /**
     * Every date between the first and last day, for the day-by-day list. Empty
     * while the dates are missing, backwards or too far apart to list.
     *
     * @return array<int, CarbonImmutable>
     */
    #[Computed]
    public function rangeDates(): array
    {
        try {
            $from = CarbonImmutable::parse($this->form['starts_on'] ?? '');
            $until = CarbonImmutable::parse($this->form['ends_on'] ?? '');
        } catch (\Throwable) {
            return [];
        }

        if ($until->lt($from) || $from->diffInDays($until) >= self::MAX_LISTED_DAYS) {
            return [];
        }

        return collect(CarbonPeriod::create($from, $until))->map(fn ($date) => CarbonImmutable::instance($date))->all();
    }

    /**
     * A one-day event is the same day at the end - pushing the first day past
     * the last moves the last day along with it rather than leaving it behind.
     */
    public function updatedFormStartsOn(string $value): void
    {
        if (blank($this->form['ends_on'] ?? null) || ($this->form['ends_on'] < $value)) {
            $this->form['ends_on'] = $value;
        }

        $this->syncDayRows();
    }

    public function updatedFormEndsOn(): void
    {
        $this->syncDayRows();
    }

    public function updatedVaries(bool $value): void
    {
        $value ? $this->syncDayRows() : $this->days = [];
    }

    /**
     * One row per listed date, so every input in the list has something to bind
     * to. A row already set keeps what it holds; a date that has fallen out of
     * the range loses its row.
     */
    protected function syncDayRows(): void
    {
        unset($this->rangeDates);

        $this->days = collect($this->rangeDates)
            ->mapWithKeys(fn (CarbonImmutable $date) => [$date->toDateString() => $this->days[$date->toDateString()] ?? [
                'event_date' => $date->toDateString(), 'start_time' => null, 'end_time' => null, 'is_skipped' => false,
            ]])
            ->all();
    }

    public function save(): bool
    {
        $creating = $this->editingId === null;

        $this->checkGate($creating ? GateAccessEnum::CREATE : GateAccessEnum::MODIFY);

        if ($this->varies) {
            $this->syncDayRows();
        }

        $this->validate();

        $service = app(ParishEventService::class);

        $bad = $service->invalidDays($this->days, $this->form['start_time'], $this->form['end_time'] ?: null);
        $this->respondError(
            __('On :dates the end time is not after the start time.', ['dates' => collect($bad)->map(fn ($date) => CarbonImmutable::parse($date)->format('D j M'))->implode(', ')]),
            if: $bad !== [],
        );

        $record = $creating ? new ParishEvent : ParishEvent::query()->findOrFail($this->editingId);

        foreach ($this->editorDefaults() as $key => $default) {
            $value = $this->form[$key] ?? $default;

            if ($key === 'status' && \is_bool($value)) {
                $value = StatusDefault::from((int) $value);
            }

            $record->{$key} = $value === '' ? null : $value;
        }

        // Read before save(): the days are rows of their own, so a change to
        // them alone leaves the event row clean and the log says so.
        $activity = app(ActivityLogService::class);
        $affected = $creating ? null : $activity->affectedColumns($record);

        $record = $service->save($record, array_values($this->days));

        $activity->logActivity(
            $creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " event: {$record->label()}",
            $affected,
            model: $record,
        );

        return $this->afterEditorSave();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $event ? __('Edit event') : __('Add event') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Set the days and the usual hours, then any day that is different.') }}</flux:text>
        </div>
        <flux:button :href="route('admin.parish.events')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to events') }}</flux:button>
    </div>

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <flux:card class="space-y-4">
                <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Parish retreat')" />
                <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line shown on the events list')" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.location" :label="__('Location')" :placeholder="__('e.g. Parish hall')" />
                    <flux:input type="url" wire:model="form.live_url" :label="__('Live stream link')" placeholder="https://youtube.com/live/…" />
                </div>
                <x-form.rich-text wire:model="form.description" name="form.description" :label="__('Description')" :placeholder="__('What happens, who it is for, what to bring…')" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('When') }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="date" wire:model.live="form.starts_on" :min="$event ? null : kParishNow()->toDateString()" :label="__('First day')" badge="required" />
                    <flux:input type="date" wire:model.live="form.ends_on" :min="$form['starts_on'] ?? kParishNow()->toDateString()" :label="__('Last day')" badge="required" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="time" wire:model="form.start_time" :label="__('Usual start time')" badge="required" />
                    <flux:input type="time" wire:model="form.end_time" :label="__('Usual end time')" />
                </div>

                @if (count($this->rangeDates) > 1)
                    <flux:switch wire:model.live="varies" :label="__('Some days keep other hours, or are skipped')" />

                    @if ($varies)
                        <div class="divide-y divide-slate-200 rounded-lg border border-slate-200 dark:divide-white/10 dark:border-white/10">
                            @foreach ($this->rangeDates as $date)
                                @php($key = $date->toDateString())
                                @php($skipped = (bool) ($days[$key]['is_skipped'] ?? false))
                                <div class="grid items-center gap-3 p-3 sm:grid-cols-[10rem_1fr_1fr_auto]" wire:key="day-{{ $key }}">
                                    <span class="text-sm font-medium">{{ $date->format('D j M') }}</span>
                                    <flux:input type="time" size="sm" wire:model="days.{{ $key }}.start_time" :disabled="$skipped" :aria-label="__('Start on :day', ['day' => $date->format('D j M')])" :placeholder="$form['start_time'] ?? ''" />
                                    <flux:input type="time" size="sm" wire:model="days.{{ $key }}.end_time" :disabled="$skipped" :aria-label="__('End on :day', ['day' => $date->format('D j M')])" :placeholder="$form['end_time'] ?? ''" />
                                    <flux:checkbox wire:model.live="days.{{ $key }}.is_skipped" :label="__('Skip')" />
                                </div>
                            @endforeach
                        </div>
                        <flux:text size="sm">{{ __('Leave a time empty to keep the usual one.') }}</flux:text>
                    @endif
                @elseif (filled($form['starts_on'] ?? null) && filled($form['ends_on'] ?? null) && empty($this->rangeDates))
                    <flux:text size="sm">{{ __('That range is too long to list day by day. Every day keeps the usual hours.') }}</flux:text>
                @endif
                <flux:error name="days" />
            </flux:card>
        </div>

        <div class="space-y-6">
            <flux:card class="space-y-4">
                <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Photograph')" />
                <flux:select wire:model="form.society_id" :label="__('Organised by')">
                    <flux:select.option value="">{{ __('The parish') }}</flux:select.option>
                    @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.image_folder_id" :label="__('Album')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['albums'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.video_id" :label="__('Video')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['videos'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.event_status" :label="__('Happening?')">
                    @foreach (StatusActivity::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <flux:switch wire:model="form.status" :label="__('Published')" />
            </flux:card>
        </div>

        <x-util.floating-actions class="lg:col-span-2">
            <x-dashboard.gate.button :gate="$pageGate" :level="$event ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save event') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    @if ($event)
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Inventory') }}</flux:heading>
            <flux:text>{{ __('What this event owns or has collected.') }}</flux:text>
            <livewire:livewire.inventory :owner-type="$event->getMorphClass()" :owner-id="$event->id" wire:key="event-inventory-{{ $event->id }}" />
        </flux:card>
    @endif

    <livewire:livewire.library.image-picker />
</div>
