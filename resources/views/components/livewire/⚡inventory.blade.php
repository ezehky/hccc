<?php

use App\Enums\InventoryConditionEnum;
use App\Services\InventoryService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One holder's inventory, listed and kept.
 *
 * Dropped onto a society's page, a harvest year, a project or an event with
 * its holder passed in and locked; InventoryService decides on every request
 * whether this account may read or change it:
 *
 *     <livewire:livewire.inventory :owner-type="$society->getMorphClass()" :owner-id="$society->id" />
 */
new class extends Component
{
    use WithFormResponseMessage;

    #[Locked]
    public string $ownerType;

    #[Locked]
    public int $ownerId;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $item = [];

    public bool $showGone = false;

    public function mount(): void
    {
        abort_unless(app(InventoryService::class)->canView(auth()->user(), $this->owner()), 404);
    }

    protected function owner(): Model
    {
        $class = Relation::getMorphedModel($this->ownerType) ?? $this->ownerType;

        abort_unless(class_exists($class) && is_subclass_of($class, Model::class), 404);

        return $class::query()->findOrFail($this->ownerId);
    }

    #[Computed]
    public function items(): Collection
    {
        return app(InventoryService::class)->itemsOf($this->owner());
    }

    #[Computed]
    public function shown(): Collection
    {
        return $this->showGone ? $this->items : $this->items->filter(fn ($item) => $item->item_condition->isHeld())->values();
    }

    #[Computed]
    public function heldValue(): float
    {
        return app(InventoryService::class)->heldValue($this->items);
    }

    #[Computed]
    public function canManage(): bool
    {
        return app(InventoryService::class)->canManage(auth()->user(), $this->owner());
    }

    public function create(): void
    {
        $this->respondError(__('You cannot change this inventory.'), ! $this->canManage);

        $this->reset('editingId');
        $this->item = app(InventoryService::class)->formDefaults();
        $this->resetValidation();

        Flux::modal('inventoryModal-'.$this->getId())->show();
    }

    public function edit(int $id): void
    {
        $this->respondError(__('You cannot change this inventory.'), ! $this->canManage);

        $record = $this->items->firstWhere('id', $id) ?? abort(404);

        $this->editingId = $record->id;
        $this->item = [
            'name' => $record->name,
            'quantity' => $record->quantity,
            'unit' => (string) $record->unit,
            'unit_value' => $record->unit_value,
            'item_condition' => $record->item_condition->value,
            'location' => (string) $record->location,
            'custodian' => (string) $record->custodian,
            'acquired_on' => $record->acquired_on?->toDateString(),
            'note' => (string) $record->note,
        ];
        $this->resetValidation();

        Flux::modal('inventoryModal-'.$this->getId())->show();
    }

    public function save(): bool
    {
        $service = app(InventoryService::class);

        $this->validate($service->formRules(), [], ['item.unit_value' => 'value', 'item.acquired_on' => 'acquired date']);

        $record = $this->editingId ? ($this->items->firstWhere('id', $this->editingId) ?? abort(404)) : null;

        $result = $service->save($this->owner(), $this->item, auth()->user(), $record);
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('inventoryModal-'.$this->getId())->close();
        unset($this->items, $this->shown, $this->heldValue);

        return $this->respondSuccess(__('Inventory updated.'));
    }

    public function delete(int $id): bool
    {
        $record = $this->items->firstWhere('id', $id) ?? abort(404);

        $reason = app(InventoryService::class)->delete($this->owner(), $record, auth()->user());
        $this->respondError(__($reason ?? ''), $reason !== null);

        unset($this->items, $this->shown, $this->heldValue);

        return $this->respondSuccess(__('Removed from the inventory.'));
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-4">
            <flux:text>{{ __('Valued items still held:') }} <span class="font-medium tabular-nums">{!! kMoneyFormat($this->heldValue, convert: false) !!}</span></flux:text>
            <flux:switch wire:model.live="showGone" :label="__('Show lost and given away')" />
        </div>
        @if ($this->canManage)
            <flux:button variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add item') }}</flux:button>
        @endif
    </div>

    @if ($this->shown->isEmpty())
        <p class="rounded-lg border border-slate-200 p-4 text-sm text-slate-500 dark:border-white/10">{{ __('Nothing on the inventory yet.') }}</p>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Item') }}</flux:table.column>
                <flux:table.column>{{ __('Quantity') }}</flux:table.column>
                <flux:table.column>{{ __('Condition') }}</flux:table.column>
                <flux:table.column>{{ __('Kept by / where') }}</flux:table.column>
                <flux:table.column>{{ __('Value') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->shown as $row)
                    <flux:table.row wire:key="inventory-{{ $row->id }}">
                        <flux:table.cell class="font-medium">{{ $row->name }}@if ($row->note)<span class="block text-xs text-slate-500">{{ $row->note }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $row->quantityLabel() }}</flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$row->item_condition->color()">{{ $row->item_condition->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell class="text-sm">{{ collect([$row->custodian, $row->location])->filter()->implode(' · ') ?: '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! $row->totalValue() !== null ? kMoneyFormat($row->totalValue(), convert: false) : '—' !!}</flux:table.cell>
                        <flux:table.cell class="text-right">
                            @if ($this->canManage)
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $row->id }})" :aria-label="__('Edit')" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $row->id }})" wire:confirm="{{ __('Remove this item altogether? To keep a record that it was lost or given away, change its condition instead.') }}" :aria-label="__('Remove')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal :name="'inventoryModal-'.$this->getId()" class="md:w-xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit item') : __('Add item') }}</flux:heading>
            <flux:input wire:model="item.name" :label="__('Item')" badge="required" :placeholder="__('e.g. Plastic chairs')" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="number" step="0.01" min="0" wire:model="item.quantity" :label="__('Quantity')" badge="required" :placeholder="__('e.g. 50')" />
                <flux:input wire:model="item.unit" :label="__('Unit')" :placeholder="__('e.g. pieces')" />
                <x-form.money-field wire:model="item.unit_value" :label="__('Value of one (optional)')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="item.item_condition" :label="__('Condition')">
                    @foreach (InventoryConditionEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model="item.acquired_on" :max="kParishNow()->toDateString()" :label="__('Acquired on')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="item.custodian" :label="__('Kept by')" :placeholder="__('e.g. Financial Secretary')" />
                <flux:input wire:model="item.location" :label="__('Where')" :placeholder="__('e.g. Parish store room')" />
            </div>
            <flux:input wire:model="item.note" :label="__('Note')" :placeholder="__('e.g. Donated by the CWO, 2025')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
