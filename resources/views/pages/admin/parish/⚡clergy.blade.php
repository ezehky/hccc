<?php

use App\Enums\ClergyGroupEnum;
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
        return Clergy::query()->inFlowOrder()->get()->groupBy(fn (Clergy $person) => $person->clergy_group->value);
    }

    protected function editorModel(): string
    {
        return Clergy::class;
    }

    protected function editorSubject(): string
    {
        return 'clergy profile';
    }

    protected function editorDefaults(): array
    {
        return [
            'title' => '', 'full_name' => '', 'position' => '', 'clergy_group' => ClergyGroupEnum::CURRENT->value,
            'bio' => '', 'image' => null, 'tenure_start' => '', 'tenure_end' => '', 'flow_order' => 1, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:60'],
            'full_name' => ['required', 'string', 'max:190'],
            'position' => ['nullable', 'string', 'max:120'],
            'clergy_group' => ['required', Rule::enum(ClergyGroupEnum::class)],
            'bio' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'tenure_start' => ['nullable', 'string', 'max:20'],
            'tenure_end' => ['nullable', 'string', 'max:20'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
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

    @foreach (ClergyGroupEnum::cases() as $group)
        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ $group->label() }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Name') }}</flux:table.column>
                    <flux:table.column>{{ __('Position') }}</flux:table.column>
                    <flux:table.column>{{ __('Tenure') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->people[$group->value] ?? [] as $person)
                        <flux:table.row wire:key="clergy-{{ $person->id }}">
                            <flux:table.cell class="font-medium">{{ $person->displayName() }}</flux:table.cell>
                            <flux:table.cell>{{ $person->position ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $person->tenure() ?? '—' }}</flux:table.cell>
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
                        <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('None added.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endforeach

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit profile') : __('Add profile') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.title" :label="__('Title')" placeholder="Rev. Fr." />
                <flux:input wire:model="form.full_name" :label="__('Full name')" badge="required" class="sm:col-span-2" :placeholder="__('e.g. John Okafor')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.position" :label="__('Position')" :placeholder="__('e.g. Parish Priest')" />
                <flux:select wire:model="form.clergy_group" :label="__('List')">
                    @foreach (ClergyGroupEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.tenure_start" :label="__('From')" :description="__('A year is fine')" :placeholder="__('e.g. 2019')" />
                <flux:input wire:model="form.tenure_end" :label="__('Until')" :placeholder="__('Leave empty if still serving')" />
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
            </div>
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Photograph')" />
            <flux:textarea wire:model="form.bio" :label="__('Approved biography')" rows="5" :placeholder="__('A short, approved biography')" />
            <flux:switch wire:model="form.status" :label="__('Published')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this profile?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the record without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>

    <livewire:livewire.library.image-picker />
</div>
