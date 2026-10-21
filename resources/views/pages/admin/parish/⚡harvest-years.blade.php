<?php

use App\Enums\GateAccessEnum;
use App\Enums\HarvestStageEnum;
use App\Models\HarvestYear;
use App\Models\ImageFolder;
use App\Services\HarvestService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Harvest years. A new year is a new row - no code change - and exactly one is
 * current at a time, chosen here rather than guessed from the calendar. Closing
 * a year archives it; nothing is deleted to start the next.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('harvest');
        $this->setPageGate('harvest');
    }

    #[Computed]
    public function years(): Collection
    {
        return HarvestYear::query()->withCount(['activities', 'assessments'])->orderByDesc('year')->get()->each(function (HarvestYear $year) {
            $year->setAttribute('verified_total', app(HarvestService::class)->verifiedTotal($year));
        });
    }

    #[Computed]
    public function albums(): Collection
    {
        return ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']);
    }

    protected function editorModel(): string
    {
        return HarvestYear::class;
    }

    protected function editorSubject(): string
    {
        return 'harvest year';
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

    protected function afterEditorChange(): void
    {
        unset($this->years);
    }

    public function makeCurrent(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $year = HarvestYear::query()->findOrFail($id);
        app(HarvestService::class)->makeCurrent($year);

        app(\App\Services\ActivityLogService::class)->logActivity(\App\Enums\ActivityActionEnum::UPDATE, " current harvest set to {$year->year}", model: $year);

        unset($this->years);

        return $this->respondSuccess(__('Harvest :year is now the current year.', ['year' => $year->year]));
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add harvest year') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Year') }}</flux:table.column>
                <flux:table.column>{{ __('Theme') }}</flux:table.column>
                <flux:table.column>{{ __('Stage') }}</flux:table.column>
                <flux:table.column>{{ __('Activities') }}</flux:table.column>
                <flux:table.column>{{ __('Verified') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->years as $year)
                    <flux:table.row wire:key="year-{{ $year->id }}">
                        <flux:table.cell class="font-medium"><a href="{{ route('admin.harvest.year', $year) }}" wire:navigate class="text-lime-700 hover:underline dark:text-lime-300">{{ $year->year }}</a> @if ($year->is_current->boolValue())<flux:badge size="sm" color="green">{{ __('Current') }}</flux:badge>@endif</flux:table.cell>
                        <flux:table.cell>{{ $year->theme ?? '—' }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$year->harvest_stage" /></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $year->activities_count }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($year->verified_total, convert: false) !!}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$year->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <flux:menu.item icon="queue-list" :href="route('admin.harvest.year', $year)" wire:navigate>{{ __('Programme & levies') }}</flux:menu.item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $year->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    @unless ($year->is_current->boolValue())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="star" wire:click="makeCurrent({{ $year->id }})">{{ __('Make current') }}</x-dashboard.gate.menu-item>
                                    @endunless
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $year->id }})">{{ $year->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No harvest years yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit harvest year') : __('Add harvest year') }}</flux:heading>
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
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <livewire:livewire.library.image-picker />
</div>
