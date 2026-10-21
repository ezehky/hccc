<?php

use App\Models\Zone;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Parish zones. Renaming one does not rewrite history - every payment kept the
 * zone's name as it was - and a zone in use is deactivated, never deleted.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('societies', 'zones');
        $this->setPageGate('societies.zones');
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->withCount('members')->orderBy('name')->get();
    }

    protected function editorModel(): string
    {
        return Zone::class;
    }

    protected function editorSubject(): string
    {
        return 'zone';
    }

    protected function editorDefaults(): array
    {
        return ['name' => '', 'description' => '', 'status' => true];
    }

    protected function editorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    protected function afterEditorChange(): void
    {
        unset($this->zones);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add zone') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Zone') }}</flux:table.column>
                <flux:table.column>{{ __('Members') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->zones as $zone)
                    <flux:table.row wire:key="zone-{{ $zone->id }}">
                        <flux:table.cell class="font-medium">{{ $zone->name }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $zone->members_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$zone->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $zone->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $zone->id }})">{{ $zone->status->isActive() ? __('Deactivate') : __('Activate') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No zones yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="modal-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit zone') : __('Add zone') }}</flux:heading>
            <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Zone 1')" />
            <flux:input wire:model="form.description" :label="__('Description')" :placeholder="__('Streets or estates in the zone')" />
            <flux:switch wire:model="form.status" :label="__('Active')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
