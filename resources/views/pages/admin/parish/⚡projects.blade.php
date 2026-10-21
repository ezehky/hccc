<?php

use App\Enums\TransactionGroupEnum;
use App\Models\Project;
use App\Services\ParishPaymentService;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Parish projects. A project collects only when it is ongoing and switched on
 * here, and shows progress only with a published target - verified money only.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'projects');
        $this->setPageGate('parish.projects');
    }

    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->inFlowOrder()->get()->each(function (Project $project) {
            $project->setAttribute('verified_total', app(ParishPaymentService::class)->verifiedTotalFor($project, TransactionGroupEnum::PROJECT));
        });
    }

    protected function editorModel(): string
    {
        return Project::class;
    }

    protected function editorSubject(): string
    {
        return 'project';
    }

    /**
     * The form lives on its own page: a description, a target, media and three switches.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.projects', 'create' => 'admin.parish.projects.create', 'edit' => 'admin.parish.projects.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->projects);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add project') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Project') }}</flux:table.column>
                <flux:table.column>{{ __('Stage') }}</flux:table.column>
                <flux:table.column>{{ __('Verified') }}</flux:table.column>
                <flux:table.column>{{ __('Target') }}</flux:table.column>
                <flux:table.column>{{ __('Collecting') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->projects as $project)
                    <flux:table.row wire:key="project-{{ $project->id }}">
                        <flux:table.cell class="font-medium">{{ $project->title }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$project->project_stage" /></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($project->verified_total, convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! $project->target_amount ? kMoneyFormat($project->target_amount, convert: false) : '—' !!}</flux:table.cell>
                        <flux:table.cell>{{ $project->isCollecting() ? __('Yes') : __('No') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$project->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $project->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $project->id }})">{{ $project->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $project->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No projects yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this project?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('A project that has received gifts keeps its history — unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
