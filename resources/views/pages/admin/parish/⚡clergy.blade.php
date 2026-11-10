<?php

use App\Enums\ClergyRankEnum;
use App\Models\Clergy;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Clergy, past priests and local ordinaries. Every profile starts unpublished,
 * and a tenure is free text so a year-only record stays year-only.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'clergy');
        $this->setPageGate('parish.clergy');
    }

    #[Computed]
    public function people(): Collection
    {
        return Clergy::query()->with('user:id,name,vocation')->inFlowOrder()->get()->groupBy(fn (Clergy $person) => $person->clergy_rank->value);
    }

    protected function editorModel(): string
    {
        return Clergy::class;
    }

    protected function editorSubject(): string
    {
        return 'clergy profile';
    }

    /**
     * The form lives on its own page, where a profile is linked to the priest's own account.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.clergy', 'create' => 'admin.parish.clergy.create', 'edit' => 'admin.parish.clergy.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->people);
    }
};
?>

<div class="space-y-6">
    <div class="flex justify-end">
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add profile') }}</x-dashboard.gate.button>
    </div>

    @foreach (ClergyRankEnum::cases() as $rank)
        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __($rank->pluralLabel()) }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Name') }}</flux:table.column>
                    <flux:table.column>{{ __('Position') }}</flux:table.column>
                    <flux:table.column>{{ __('Tenure') }}</flux:table.column>
                    <flux:table.column>{{ __('Serving') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->people[$rank->value] ?? [] as $person)
                        <flux:table.row wire:key="clergy-{{ $person->id }}">
                            <flux:table.cell class="font-medium">{{ $person->displayName() }}</flux:table.cell>
                            <flux:table.cell>{{ $person->position ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $person->tenure() ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ __($person->clergy_group->label()) }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$person->status" /></flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                    <flux:menu>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $person->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $person->id }})">{{ $person->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $person->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('None added.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endforeach

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this profile?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the record without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
