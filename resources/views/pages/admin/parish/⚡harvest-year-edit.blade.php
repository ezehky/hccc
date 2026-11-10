<?php

use App\Enums\HarvestStageEnum;
use App\Models\HarvestYear;
use App\Models\ImageFolder;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Set up or edit one harvest year: its theme, dates, stage and the public levy
 * guidance. Activities, levies and leaders are managed on the year's own
 * screen.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?HarvestYear $harvestYear = null;

    public function mount(): void
    {
        $this->loadEditor('harvest', $this->harvestYear);

        kSetSiteTitle('harvest', $this->harvestYear ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return HarvestYear::class;
    }

    protected function editorSubject(): string
    {
        return 'harvest year';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.harvest', 'create' => 'admin.harvest.create', 'edit' => 'admin.harvest.edit'];
    }

    #[Computed]
    public function albums(): Collection
    {
        return ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']);
    }

    protected function editorDefaults(): array
    {
        return [
            'year' => (int) kParishNow()->year, 'theme' => '', 'intro' => '', 'image' => null, 'starts_on' => null, 'ends_on' => null,
            'harvest_stage' => HarvestStageEnum::PLANNING->value, 'levy_guidance' => '', 'show_progress' => false,
            'allow_late_settlement' => false, 'image_folder_id' => null, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:1990', 'max:2200', Rule::unique(HarvestYear::class, 'year')->ignore($this->editingId)],
            'theme' => ['nullable', 'string', 'max:190'],
            'intro' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:form.starts_on'],
            'harvest_stage' => ['required', Rule::enum(HarvestStageEnum::class)],
            'levy_guidance' => ['nullable', 'string', 'max:3000'],
            'show_progress' => ['boolean'],
            'allow_late_settlement' => ['boolean'],
            'image_folder_id' => ['nullable', 'integer'],
            'status' => ['boolean'],
        ];
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $harvestYear ? __('Edit harvest year') : __('Add harvest year') }}</flux:heading>
        </div>
        <flux:button :href="route('admin.harvest')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to harvest') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.number-field wire:model.number="form.year" :label="__('Year')" badge="required" />
                <flux:input wire:model="form.theme" :label="__('Theme')" class="sm:col-span-2" :placeholder="__('e.g. A cheerful giver')" />
            </div>
            <flux:textarea wire:model="form.intro" :label="__('Introduction')" rows="3" :placeholder="__('A short welcome for this year’s harvest')" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="date" wire:model="form.starts_on" :label="__('Starts')" />
                <flux:input type="date" wire:model="form.ends_on" :label="__('Final day')" />
                <flux:select wire:model="form.harvest_stage" :label="__('Stage')">
                    @foreach (HarvestStageEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <flux:textarea wire:model="form.levy_guidance" :label="__('Levy & contribution guidance (public)')" rows="3" :placeholder="__('How levies and contributions are assessed and paid')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Cover image')" />
            <flux:select wire:model="form.image_folder_id" :label="__('Gallery album')">
                <flux:select.option value="">{{ __('None') }}</flux:select.option>
                @foreach ($this->albums as $album)<flux:select.option :value="$album->id">{{ $album->name }}</flux:select.option>@endforeach
            </flux:select>
            <div class="space-y-3">
                <flux:switch wire:model="form.show_progress" :label="__('Show the verified total publicly')" :description="__('Aggregate only; never individual balances.')" />
                <flux:switch wire:model="form.allow_late_settlement" :label="__('Accept payments after closing')" />
                <flux:switch wire:model="form.status" :label="__('Published')" />
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$harvestYear ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save harvest year') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
