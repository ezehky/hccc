<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusDefault;
use App\Models\MassOccurrence;
use App\Models\MassRule;
use App\Services\ActivityLogService;
use App\Services\MassScheduleService;
use App\Services\OutstationService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The Mass schedule: the recurring week, and dated changes to it.
 *
 * The two are deliberately separate tools. "Change a date" moves or cancels
 * the chosen occurrences and never touches the rule; "Recurring week" edits the
 * rule, which only affects occurrences generated from then on. Every dated
 * change is previewed first - original time, new time, how many intentions are
 * attached - and only then applied.
 */
new class extends Component
{
    use WithGateProps;

    // Rule form
    public ?int $ruleId = null;

    public int $rule_weekday = 1;

    public string $rule_time = '06:00';

    public ?int $rule_capacity = null;

    public bool $rule_status = true;

    /** "" is the parish church, else an outstation's id. */
    public string $rule_outstation = '';

    // Override form
    /** "all", "" for the parish church, or an outstation's id. */
    public string $override_church = 'all';

    public string $scope = 'date';

    public string $override_date = '';

    public string $override_from = '';

    public string $override_until = '';

    /** @var array<int, string> */
    public array $override_weekdays = [];

    public string $override_time = '';

    public string $action = 'move';

    public string $new_time = '';

    public string $reason = '';

    public bool $previewed = false;

    // Special Mass
    public string $special_date = '';

    public string $special_time = '';

    public string $special_title = '';

    public string $special_outstation = '';

    public function mount(): void
    {
        kSetSiteTitle('mass', 'schedule');
        $this->setPageGate('mass.schedule');

        $this->override_date = $this->special_date = kParishNow()->addDay()->toDateString();
        $this->override_from = kParishNow()->addDay()->toDateString();
        $this->override_until = kParishNow()->addDays(14)->toDateString();
    }

    #[Computed]
    public function recurring(): Collection
    {
        return MassRule::query()->with('outstation')->inWeekOrder()->get()->groupBy('weekday');
    }

    /**
     * Empty for a parish with no outstations, and then no church picker shows.
     */
    #[Computed]
    public function outstations(): Collection
    {
        return app(OutstationService::class)->all();
    }

    #[Computed]
    public function parishChurch(): string
    {
        return app(OutstationService::class)->parishChurchLabel();
    }

    #[Computed]
    public function targets(): Collection
    {
        return app(MassScheduleService::class)->overrideTargets(
            $this->scope === 'date' ? array_filter([$this->override_date]) : [],
            $this->scope === 'range' ? $this->override_from : null,
            $this->scope === 'range' ? $this->override_until : null,
            array_map('intval', $this->override_weekdays),
            $this->override_time ?: null,
            $this->override_church === 'all' ? null : $this->override_church,
        );
    }

    #[Computed]
    public function exceptions(): Collection
    {
        return app(MassScheduleService::class)->upcomingExceptions(60);
    }

    public function updated(string $property): void
    {
        // Any change to what is targeted invalidates the preview the operator saw.
        if (! \in_array($property, ['reason', 'new_time'], true)) {
            $this->previewed = false;
        }
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // RECURRING RULES

    public function newRule(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->reset('ruleId', 'rule_capacity', 'rule_outstation');
        $this->rule_status = true;
        Flux::modal('ruleModal')->show();
    }

    public function editRule(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $rule = MassRule::query()->findOrFail($id);
        $this->ruleId = $rule->id;
        $this->rule_weekday = $rule->weekday;
        $this->rule_time = $rule->start_time;
        $this->rule_capacity = $rule->capacity;
        $this->rule_status = $rule->status->isActive();
        $this->rule_outstation = (string) ($rule->outstation_id ?? '');

        Flux::modal('ruleModal')->show();
    }

    public function saveRule(): bool
    {
        $this->checkGate($this->ruleId ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);

        $outstationId = app(OutstationService::class)->idFrom($this->rule_outstation);

        // One Mass per day and time in each church. Checked here for the parish
        // church too, where the unique index cannot see the clash.
        $this->validate([
            'rule_outstation' => ['nullable', Rule::exists('outstations', 'id')],
            'rule_weekday' => ['required', 'integer', 'between:0,6'],
            'rule_time' => ['required', 'date_format:H:i', Rule::unique(MassRule::class, 'start_time')->where('weekday', $this->rule_weekday)->where('outstation_id', $outstationId)->ignore($this->ruleId)],
            'rule_capacity' => ['nullable', 'integer', 'min:1'],
        ], [], ['rule_time' => 'time', 'rule_outstation' => 'church']);

        $rule = $this->ruleId ? MassRule::query()->findOrFail($this->ruleId) : new MassRule;
        $rule->outstation_id = $outstationId;
        $rule->weekday = $this->rule_weekday;
        $rule->start_time = $this->rule_time;
        $rule->capacity = $this->rule_capacity;
        $rule->status = StatusDefault::from((int) $this->rule_status);
        $moved = $rule->exists && $rule->isDirty('outstation_id');
        $rule->save();

        // A rule moved to another church takes its future dates, and their
        // intentions, along with it.
        if ($moved) {
            app(MassScheduleService::class)->relocateFutureOccurrences($rule);
        }

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::MASS_SCHEDULE_CHANGE, 'recurring rule '.$rule->label().($rule->status->isActive() ? '' : ' (off)'), model: $rule);

        // New occurrences only. Dates already generated - and any change made to
        // them - are left exactly as they are.
        app(MassScheduleService::class)->generate();

        Flux::modal('ruleModal')->close();
        unset($this->recurring);

        return $this->respondSuccess(__('Recurring schedule saved. Future dates have been generated; dates already on the calendar were not changed.'));
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // DATED CHANGES

    public function preview(): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate($this->overrideRules());

        $this->respondError(__('No Masses match. Nothing would change.'), $this->targets->isEmpty());

        $this->previewed = true;
    }

    public function apply(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate($this->overrideRules());

        $this->respondError(__('Preview the change before applying it.'), ! $this->previewed);

        $service = app(MassScheduleService::class);

        $result = $this->action === 'move'
            ? $service->moveTo($this->targets, $this->new_time, $this->reason ?: null)
            : $service->cancel($this->targets, $this->reason);

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        $this->previewed = false;
        $this->reset('reason');
        unset($this->targets, $this->exceptions);

        return $this->respondSuccess(trans_choice(':count Mass changed.|:count Masses changed.', (int) $result));
    }

    public function restore(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        app(MassScheduleService::class)->restore(MassOccurrence::query()->findOrFail($id));
        unset($this->exceptions);

        return $this->respondSuccess(__('Restored to the usual schedule.'));
    }

    public function addSpecial(): bool
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->validate([
            'special_date' => ['required', 'date', 'after_or_equal:today'],
            'special_time' => ['required', 'date_format:H:i'],
            'special_title' => ['nullable', 'string', 'max:120'],
            'special_outstation' => ['nullable', Rule::exists('outstations', 'id')],
        ], [], ['special_date' => 'date', 'special_time' => 'time', 'special_outstation' => 'church']);

        app(MassScheduleService::class)->addSpecial(
            $this->special_date,
            $this->special_time,
            $this->special_title ?: null,
            outstationId: app(OutstationService::class)->idFrom($this->special_outstation),
        );

        $this->reset('special_time', 'special_title', 'special_outstation');
        unset($this->exceptions);

        return $this->respondSuccess(__('Additional Mass added.'));
    }

    public function deleteSpecial(int $id): bool
    {
        $this->checkGate(GateAccessEnum::FULL, __('Deleting a Mass needs full access to the schedule.'));

        $reason = app(MassScheduleService::class)->deleteSpecial(MassOccurrence::query()->findOrFail($id));
        $this->respondError(__($reason ?? ''), if: $reason !== null);

        unset($this->exceptions);

        return $this->respondSuccess(__('Special Mass deleted.'));
    }

    protected function overrideRules(): array
    {
        return [
            'scope' => ['required', Rule::in(['date', 'range'])],
            'override_date' => [Rule::requiredIf($this->scope === 'date'), 'nullable', 'date'],
            'override_from' => [Rule::requiredIf($this->scope === 'range'), 'nullable', 'date'],
            'override_until' => [Rule::requiredIf($this->scope === 'range'), 'nullable', 'date', 'after_or_equal:override_from'],
            'override_time' => ['nullable', 'date_format:H:i'],
            'override_church' => ['required', 'string'],
            'action' => ['required', Rule::in(['move', 'cancel'])],
            'new_time' => [Rule::requiredIf($this->action === 'move'), 'nullable', 'date_format:H:i'],
            'reason' => [Rule::requiredIf($this->action === 'cancel'), 'nullable', 'string', 'max:200'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['override_date' => 'date', 'override_from' => 'from', 'override_until' => 'until', 'new_time' => 'new time'];
    }
};
?>

<div class="space-y-6">
    <div class="grid gap-6 xl:grid-cols-5">
        {{-- Dated changes --}}
        <flux:card class="space-y-5 xl:col-span-3">
            <div>
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Change a date') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Move or cancel particular Masses. The recurring week is not touched, and intentions stay attached to a moved Mass.') }}</flux:text>
            </div>

            <form wire:submit="preview" class="space-y-4">
                <flux:radio.group wire:model.live="scope" variant="segmented" class="max-w-sm">
                    <flux:radio value="date" :label="__('One date')" />
                    <flux:radio value="range" :label="__('Range of dates')" />
                </flux:radio.group>

                @if ($scope === 'date')
                    <flux:input type="date" wire:model.live="override_date" :label="__('Date')" class="max-w-xs" />
                @else
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input type="date" wire:model.live="override_from" :label="__('From')" />
                        <flux:input type="date" wire:model.live="override_until" :label="__('Until')" />
                    </div>
                    <flux:checkbox.group wire:model.live="override_weekdays" :label="__('Only on (leave empty for every day in the range)')" variant="buttons" class="flex flex-wrap gap-2">
                        @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                            <flux:checkbox :value="(string) $weekday" :label="kWeekdayName($weekday, short: true)" />
                        @endforeach
                    </flux:checkbox.group>
                @endif

                @if ($this->outstations->isNotEmpty())
                    <flux:select wire:model.live="override_church" :label="__('Church')" class="max-w-xs">
                        <flux:select.option value="all">{{ __('Every church') }}</flux:select.option>
                        <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                        @foreach ($this->outstations as $outstation)
                            <flux:select.option :value="(string) $outstation->id">{{ $outstation->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input type="time" wire:model.live="override_time" :label="__('Only the Mass at (optional)')" />
                    <flux:select wire:model.live="action" :label="__('Change')">
                        <flux:select.option value="move">{{ __('Move to a new time') }}</flux:select.option>
                        <flux:select.option value="cancel">{{ __('Cancel') }}</flux:select.option>
                    </flux:select>
                    @if ($action === 'move')
                        <flux:input type="time" wire:model="new_time" :label="__('New time')" />
                    @endif
                </div>
                <flux:input wire:model="reason" :label="$action === 'cancel' ? __('Public notice (required)') : __('Public notice (optional)')" :placeholder="__('e.g. Moved for the parish feast')" />

                <div class="flex gap-2">
                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit">{{ __('Preview') }}</x-dashboard.gate.button>
                    @if ($previewed)
                        <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="button" variant="primary" wire:click="apply">{{ __('Apply to :count', ['count' => $this->targets->count()]) }}</x-dashboard.gate.button>
                    @endif
                </div>
            </form>

            @if ($previewed)
                <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10">
                    <p class="text-sm font-medium text-amber-900 dark:text-amber-200">
                        {{ __(':count Mass(es) will change; :intentions intention(s) are attached.', ['count' => $this->targets->count(), 'intentions' => $this->targets->sum('active_items_count')]) }}
                    </p>
                    <ul class="mt-2 max-h-56 space-y-1 overflow-y-auto text-sm">
                        @foreach ($this->targets as $occurrence)
                            <li class="flex justify-between gap-3">
                                <span>{{ $occurrence->mass_date->format('D j M') }} · {{ $occurrence->timeAndPlace() }} @if ($action === 'move' && $new_time) → {{ kParishTime($new_time) }} @endif</span>
                                <span class="text-slate-600">{{ trans_choice(':count intention|:count intentions', $occurrence->active_items_count) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </flux:card>

        {{-- Recurring week --}}
        <flux:card class="space-y-4 xl:col-span-2">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Recurring week') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Changes apply to dates generated from now on.') }}</flux:text>
                </div>
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" size="sm" icon="plus" wire:click="newRule">{{ __('Add') }}</x-dashboard.gate.button>
            </div>
            <dl class="divide-y divide-slate-100 dark:divide-white/5">
                @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                    <div class="flex items-center justify-between gap-3 py-2 text-sm">
                        <dt class="font-medium">{{ kWeekdayName($weekday) }}</dt>
                        <dd class="flex flex-wrap justify-end gap-1">
                            @forelse ($this->recurring[$weekday] ?? [] as $rule)
                                <button type="button" wire:click="editRule({{ $rule->id }})" @class(['rounded-md px-2 py-0.5 tabular-nums', 'bg-slate-100 dark:bg-white/10' => $rule->status->isActive() && ! $rule->outstation, 'bg-brand-50 text-brand-800 dark:bg-brand-500/10 dark:text-brand-200' => $rule->status->isActive() && $rule->outstation, 'bg-red-50 text-red-700 line-through' => ! $rule->status->isActive()]) @if ($rule->outstation) title="{{ $rule->outstation->name }}" @endif>{{ kParishTime($rule->start_time) }}@if ($rule->outstation) <span class="text-xs">· {{ str($rule->outstation->name)->limit(14) }}</span>@endif</button>
                            @empty
                                <span class="text-slate-400">—</span>
                            @endforelse
                        </dd>
                    </div>
                @endforeach
            </dl>
        </flux:card>
    </div>

    <div class="grid gap-6 xl:grid-cols-5">
        <flux:card class="space-y-3 xl:col-span-3">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Upcoming exceptions') }}</flux:heading>
            @forelse ($this->exceptions as $exception)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-white/10">
                    <span>{{ $exception->mass_date->format('D j M Y') }} ·
                        @if ($exception->status->isCancelled()) {{ $exception->timeAndPlace() }} <flux:badge size="sm" color="red">{{ __('Cancelled') }}</flux:badge>
                        @elseif ($exception->is_special) {{ $exception->timeAndPlace() }} <flux:badge size="sm" color="blue">{{ $exception->title ?: __('Additional') }}</flux:badge>
                        @else {{ kParishTime($exception->original_time) }} → {{ $exception->timeAndPlace() }}
                        @endif
                    </span>
                    @if ($exception->is_special)
                        <x-dashboard.gate.button :gate="$pageGate" :level="$gateFull" size="sm" variant="ghost" icon="trash" wire:click="deleteSpecial({{ $exception->id }})" wire:confirm="{{ __('Delete this special Mass? This cannot be undone.') }}">{{ __('Delete') }}</x-dashboard.gate.button>
                    @else
                        <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="ghost" wire:click="restore({{ $exception->id }})">{{ __('Restore') }}</x-dashboard.gate.button>
                    @endif
                </div>
            @empty
                <flux:text>{{ __('None in the next 60 days.') }}</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="space-y-3 xl:col-span-2">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Add a special Mass') }}</flux:heading>
            <form wire:submit="addSpecial" class="space-y-3">
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input type="date" wire:model="special_date" :min="kParishNow()->toDateString()" :label="__('Date')" />
                    <flux:input type="time" wire:model="special_time" :label="__('Time')" />
                </div>
                <flux:input wire:model="special_title" :label="__('Title')" :placeholder="__('e.g. Feast of the Holy Cross, funeral Mass')" />
                @if ($this->outstations->isNotEmpty())
                    <flux:select wire:model="special_outstation" :label="__('Church')">
                        <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                        @foreach ($this->outstations as $outstation)
                            <flux:select.option :value="(string) $outstation->id">{{ $outstation->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" type="submit" icon="plus">{{ __('Add Mass') }}</x-dashboard.gate.button>
            </form>
        </flux:card>
    </div>

    <flux:modal name="ruleModal" class="modal-md">
        <form wire:submit="saveRule" class="space-y-4">
            <flux:heading size="lg">{{ $ruleId ? __('Edit recurring Mass') : __('Add recurring Mass') }}</flux:heading>
            <flux:callout icon="information-circle" class="text-sm">{{ __('This changes the usual week. To change one date, use “Change a date” instead.') }}</flux:callout>
            @if ($this->outstations->isNotEmpty())
                <flux:select wire:model="rule_outstation" :label="__('Church')">
                    <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                    @foreach ($this->outstations as $outstation)
                        <flux:select.option :value="(string) $outstation->id">{{ $outstation->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="rule_weekday" :label="__('Day')">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)<flux:select.option :value="$weekday">{{ kWeekdayName($weekday) }}</flux:select.option>@endforeach
                </flux:select>
                <flux:input type="time" wire:model="rule_time" :label="__('Time')" />
            </div>
            <x-form.number-field wire:model.number="rule_capacity" :label="__('Intention capacity (empty = unlimited)')" />
            <flux:switch wire:model="rule_status" :label="__('Active')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
