<?php

use App\Enums\GateAccessEnum;
use App\Models\HarvestYear;
use App\Services\HarvestService;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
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

    protected function editorModel(): string
    {
        return HarvestYear::class;
    }

    protected function editorSubject(): string
    {
        return 'harvest year';
    }

    /**
     * The form lives on its own page: dates, guidance, media and switches.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.harvest', 'create' => 'admin.harvest.create', 'edit' => 'admin.harvest.edit'];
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
                        <flux:table.cell class="font-medium"><a href="{{ route('admin.harvest.year', $year) }}" wire:navigate class="text-brand-700 hover:underline dark:text-brand-300">{{ $year->year }}</a> @if ($year->is_current->boolValue())<flux:badge size="sm" color="green">{{ __('Current') }}</flux:badge>@endif</flux:table.cell>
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

</div>
