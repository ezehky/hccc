<?php

use App\Enums\MassPricingEnum;
use App\Models\IntentionType;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Intention types and their offering rules. Nothing is priced until somebody
 * sets it here: a new install has no types, and a new type starts unpublished
 * with no amount, so no offering is ever assumed.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('mass', 'intention-types');
        $this->setPageGate('mass.intention-types');
    }

    #[Computed]
    public function types(): Collection
    {
        return IntentionType::query()->withCount('bookings')->inFlowOrder()->get();
    }

    protected function editorModel(): string
    {
        return IntentionType::class;
    }

    protected function editorSubject(): string
    {
        return 'intention type';
    }

    protected function editorDefaults(): array
    {
        return [
            'name' => '',
            'guidance' => '',
            'pricing_mode' => MassPricingEnum::FREE->value,
            'amount' => 0,
            'requires_approval' => false,
            'flow_order' => 1,
            'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'guidance' => ['nullable', 'string', 'max:1000'],
            'pricing_mode' => ['required', Rule::enum(MassPricingEnum::class)],
            'amount' => ['required', 'numeric', 'min:0'],
            'requires_approval' => ['boolean'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    protected function editorFill(Model $record): array
    {
        return [
            'name' => $record->name,
            'guidance' => $record->guidance,
            'pricing_mode' => $record->pricing_mode->value,
            'amount' => (float) $record->amount,
            'requires_approval' => $record->requires_approval,
            'flow_order' => $record->flow_order,
            'status' => $record->status->isActive(),
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->name).'-'.substr(md5(uniqid()), 0, 4);
        $record->currency = $record->currency ?: config('parish.currency', 'NGN');

        // A free intention carries no amount, whatever was typed.
        if ($record->pricing_mode === MassPricingEnum::FREE) {
            $record->amount = 0;
        }
    }

    protected function afterEditorChange(): void
    {
        unset($this->types);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:text>{{ __('What people can book Masses for, and how each is priced. A change here never re-prices a booking already submitted — each booking keeps the price it was quoted.') }}</flux:text>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add type') }}</x-dashboard.gate.button>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Pricing') }}</flux:table.column>
                <flux:table.column>{{ __('Amount') }}</flux:table.column>
                <flux:table.column>{{ __('Approval') }}</flux:table.column>
                <flux:table.column>{{ __('Bookings') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->types as $type)
                    <flux:table.row wire:key="type-{{ $type->id }}">
                        <flux:table.cell class="font-medium">{{ $type->name }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$type->pricing_mode" /></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! $type->pricing_mode->isFree() ? '—' : kMoneyFormat($type->amount, convert: false) !!}</flux:table.cell>
                        <flux:table.cell>{{ $type->requires_approval ? __('Required') : __('No') }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $type->bookings_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$type->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $type->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $type->id }})">{{ $type->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $type->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No intention types yet. Online booking stays closed until at least one is published.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="modal-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit intention type') : __('Add intention type') }}</flux:heading>
            <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Thanksgiving')" />
            <flux:textarea wire:model="form.guidance" :label="__('Guidance shown to the offerer')" rows="2" :placeholder="__('What the offerer should know before booking')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="form.pricing_mode" :label="__('Pricing')">
                    @foreach (MassPricingEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if (($form['pricing_mode'] ?? '') !== 'free')
                    <x-form.money-field wire:model="form.amount" :label="($form['pricing_mode'] ?? '') === 'voluntary' ? __('Minimum offering') : __('Amount')" />
                @endif
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
                <div class="space-y-3 pt-6">
                    <flux:switch wire:model="form.requires_approval" :label="__('Catechist approval required')" />
                    <flux:switch wire:model="form.status" :label="__('Published')" />
                </div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this intention type?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('A type with bookings cannot be deleted — unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
