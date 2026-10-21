<?php

use App\Models\HistoryMilestone;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Parish history. Month and day are optional on purpose: a milestone known only
 * to the year is entered as the year and shown as the year.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'history');
        $this->setPageGate('parish.history');
    }

    #[Computed]
    public function milestones(): Collection
    {
        return HistoryMilestone::query()->chronological()->get();
    }

    protected function editorModel(): string
    {
        return HistoryMilestone::class;
    }

    protected function editorSubject(): string
    {
        return 'history milestone';
    }

    /**
     * The form lives on its own page, with the description in the rich-text editor.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.history', 'create' => 'admin.parish.history.create', 'edit' => 'admin.parish.history.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->milestones);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:text>{{ __('Only verified facts. Leave month and day empty when the record does not give them.') }}</flux:text>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add milestone') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('Milestone') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->milestones as $milestone)
                    <flux:table.row wire:key="milestone-{{ $milestone->id }}">
                        <flux:table.cell class="tabular-nums">{{ $milestone->dateLabel() }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $milestone->title }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$milestone->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $milestone->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $milestone->id }})">{{ $milestone->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $milestone->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No milestones yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this milestone?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
