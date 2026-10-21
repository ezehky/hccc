<?php

use App\Models\Vacancy;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'vacancies');
        $this->setPageGate('parish.vacancies');
    }

    #[Computed]
    public function vacancies(): Collection
    {
        return Vacancy::query()->latest('id')->get();
    }

    protected function editorModel(): string
    {
        return Vacancy::class;
    }

    protected function editorSubject(): string
    {
        return 'vacancy';
    }

    /**
     * The form lives on its own page: the role and how to apply are long.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.vacancies', 'create' => 'admin.parish.vacancies.create', 'edit' => 'admin.parish.vacancies.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->vacancies);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add vacancy') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Title') }}</flux:table.column>
                <flux:table.column>{{ __('Closes') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->vacancies as $vacancy)
                    <flux:table.row wire:key="vacancy-{{ $vacancy->id }}">
                        <flux:table.cell class="font-medium">{{ $vacancy->title }}</flux:table.cell>
                        <flux:table.cell>{{ $vacancy->closes_on?->format('j M Y') ?? __('Open') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$vacancy->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $vacancy->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $vacancy->id }})">{{ $vacancy->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $vacancy->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No vacancies.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this vacancy?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
