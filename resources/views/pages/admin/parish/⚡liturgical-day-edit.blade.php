<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\StatusDefault;
use App\Models\LiturgicalDay;
use App\Services\ActivityLogService;
use App\Services\LiturgyService;
use App\Traits\WithRecordEditor;
use Livewire\Component;

/**
 * Enter or correct one liturgical day: its title, rank and colour, the four
 * readings, the saint and a reflection.
 *
 * Citations always; the reading texts only where the parish may reproduce
 * them. A day the readings feed filled in becomes the parish's own the moment
 * it is saved here, and the feed never touches it again.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?LiturgicalDay $liturgicalDay = null;

    public function mount(): void
    {
        $this->loadEditor('mass.liturgical-days', $this->liturgicalDay);

        // A new day opened from a date on the list arrives with it.
        if (! $this->liturgicalDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request('date'))) {
            $this->form['liturgical_date'] = request('date');
        }

        kSetSiteTitle('mass', 'liturgical-days', $this->liturgicalDay ? 'edit day' : 'new day');
    }

    protected function editorModel(): string
    {
        return LiturgicalDay::class;
    }

    protected function editorSubject(): string
    {
        return 'liturgical day';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.mass.liturgical-days', 'create' => 'admin.mass.liturgical-days.create', 'edit' => 'admin.mass.liturgical-days.edit'];
    }

    protected function editorDefaults(): array
    {
        return app(LiturgyService::class)->formDefaults();
    }

    protected function editorRules(): array
    {
        return app(LiturgyService::class)->formRules($this->editingId);
    }

    public function save(): bool
    {
        $creating = $this->editingId === null;

        $this->checkGate($creating ? GateAccessEnum::CREATE : GateAccessEnum::MODIFY);
        $this->validate();

        $record = $creating ? new LiturgicalDay : LiturgicalDay::query()->findOrFail($this->editingId);

        foreach ($this->editorDefaults() as $key => $default) {
            $value = $this->form[$key] ?? $default;

            if ($key === 'status' && \is_bool($value)) {
                $value = StatusDefault::from((int) $value);
            }

            $record->{$key} = $value === '' ? null : $value;
        }

        app(LiturgyService::class)->prepare($record);

        $this->respondPrimary(if: ! $creating && $record->isClean());

        $activity = app(ActivityLogService::class);
        $affected = $creating ? null : $activity->affectedColumns($record);

        $record->save();

        $activity->logActivity(
            $creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " liturgical day: {$record->label()}",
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
            <flux:heading level="1" size="xl">{{ $liturgicalDay ? __('Edit liturgical day') : __('Add liturgical day') }}</flux:heading>
            <flux:text class="mt-1">{{ __('From the parish’s approved ordo. Nothing shows on the public pages until it is published.') }}</flux:text>
        </div>
        <flux:button :href="route('admin.mass.liturgical-days')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to liturgical days') }}</flux:button>
    </div>

    @if ($liturgicalDay?->content_source->isFetched())
        <flux:callout icon="cloud-arrow-down" color="sky">
            {{ __('This day was filled in from :source. Saving it here makes it the parish’s own, and the feed will not change it again.', ['source' => $liturgicalDay->content_source->label()]) }}
        </flux:callout>
    @endif

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <flux:card class="space-y-4">
                <flux:input wire:model="form.title" :label="__('Title of the day')" :placeholder="__('e.g. Tuesday of the Twenty-Seventh Week in Ordinary Time')" badge="required" />
            </flux:card>

            <flux:card class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Readings') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Citations always. Add the text only where the parish may reproduce it; otherwise the citation shows alone.') }}</flux:text>
                </div>
                @foreach (['first_reading' => __('First reading'), 'psalm' => __('Responsorial psalm'), 'second_reading' => __('Second reading'), 'alleluia' => __('Alleluia / verse before the Gospel'), 'gospel' => __('Gospel')] as $key => $label)
                    <div class="space-y-3" wire:key="reading-{{ $key }}">
                        <flux:input wire:model="form.{{ $key }}" :label="$label" :placeholder="__('e.g. Luke 10:38-42')" />
                        <x-form.rich-text wire:model="form.{{ $key }}_text" name="form.{{ $key }}_text" :label="__(':reading text (optional)', ['reading' => $label])" :placeholder="__('The text of the reading…')" />
                    </div>
                @endforeach
                <flux:input wire:model="form.gospel_theme" :label="__('Gospel theme')" :description="__('One line shown on the homepage. Left empty, the homepage shows a standing prayer instead.')" :placeholder="__('e.g. “Peace I leave with you; my peace I give to you” (Jn 14:27)')" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Reflection') }}</flux:heading>
                <x-form.rich-text wire:model="form.reflection" name="form.reflection" :label="__('Reflection on the readings')" :placeholder="__('A homily or reflection for the day…')" />
                <flux:input wire:model="form.reflection_author" :label="__('Written by')" :placeholder="__('e.g. Rev. Fr. John Okafor')" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Saint of the day') }}</flux:heading>
                <flux:input wire:model="form.saint_name" :label="__('Saint or celebration')" :placeholder="__('e.g. Our Lady of the Rosary')" />
                <x-form.rich-text wire:model="form.saint_summary" name="form.saint_summary" :label="__('Story')" :placeholder="__('The life of the saint, or the meaning of the feast…')" />
                <x-form.rich-text wire:model="form.saint_prayer" name="form.saint_prayer" :label="__('Prayer')" :placeholder="__('A prayer for the day…')" />
            </flux:card>
        </div>

        <div class="space-y-6">
            <flux:card class="space-y-4">
                <flux:input type="date" wire:model="form.liturgical_date" :label="__('Date')" badge="required" />
                <flux:select wire:model="form.day_rank" :label="__('Rank')">
                    @foreach (LiturgicalRankEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.liturgical_colour" :label="__('Colour')">
                    @foreach (LiturgicalColourEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <x-parish.image-pick key="saint_image" :value="$form['saint_image'] ?? null" :label="__('Saint image')" />
                <flux:switch wire:model="form.status" :label="__('Published')" />
            </flux:card>
        </div>

        <x-util.floating-actions class="lg:col-span-2">
            <x-dashboard.gate.button :gate="$pageGate" :level="$liturgicalDay ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save day') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
