<?php

use App\Enums\TransactionGroupEnum;
use App\Models\BankAccount;
use App\Services\BankAccountService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One holder's bank accounts, listed and kept.
 *
 * The same list on the parish finance screen, a society's page and a harvest
 * year - the holder is passed in and locked, and BankAccountService decides
 * on every request whether this account may change anything:
 *
 *     <livewire:livewire.bank-accounts />                                       (the parish)
 *     <livewire:livewire.bank-accounts :owner-type="$society->getMorphClass()" :owner-id="$society->id" />
 */
new class extends Component
{
    use WithFormResponseMessage;

    #[Locked]
    public ?string $ownerType = null;

    #[Locked]
    public ?int $ownerId = null;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $account = [];

    public function mount(): void
    {
        // Resolved once now so a holder that does not exist is a 404 here,
        // not an empty list that looks like "no accounts yet".
        $this->owner();
    }

    protected function owner(): ?Model
    {
        if (! $this->ownerType) {
            return null;
        }

        $class = Relation::getMorphedModel($this->ownerType) ?? $this->ownerType;

        abort_unless(class_exists($class) && is_subclass_of($class, Model::class), 404);

        return $class::query()->findOrFail($this->ownerId);
    }

    #[Computed]
    public function accounts(): Collection
    {
        return app(BankAccountService::class)->accountsOf($this->owner());
    }

    #[Computed]
    public function purposes(): array
    {
        return app(BankAccountService::class)->purposes();
    }

    #[Computed]
    public function canManage(): bool
    {
        $service = app(BankAccountService::class);

        // The parish's Mass-offering account can be kept by the catechist's office
        // alone, so the parish list offers the button to either.
        return $service->canManage(auth()->user(), $this->owner())
            || ($this->ownerType === null && $service->canManage(auth()->user(), null, TransactionGroupEnum::MASS_OFFERING));
    }

    public function create(): void
    {
        $this->respondError(__('You cannot manage these bank accounts.'), ! $this->canManage);

        $this->reset('editingId');
        $this->account = app(BankAccountService::class)->formDefaults();
        $this->resetValidation();

        Flux::modal('bankAccountModal-'.$this->getId())->show();
    }

    public function edit(int $id): void
    {
        $this->respondError(__('You cannot manage these bank accounts.'), ! $this->canManage);

        $record = $this->accounts->firstWhere('id', $id) ?? abort(404);

        $this->editingId = $record->id;
        $this->account = [
            'purpose' => $record->purpose?->value ?? '',
            'bank_name' => $record->bank_name,
            'account_name' => $record->account_name,
            'account_number' => $record->account_number,
            'note' => (string) $record->note,
            'flow_order' => $record->flow_order,
            'status' => $record->status->isActive(),
        ];
        $this->resetValidation();

        Flux::modal('bankAccountModal-'.$this->getId())->show();
    }

    public function save(): bool
    {
        $service = app(BankAccountService::class);

        $this->validate($service->formRules(), [], ['account.account_number' => 'account number', 'account.bank_name' => 'bank']);

        $record = $this->editingId ? ($this->accounts->firstWhere('id', $this->editingId) ?? abort(404)) : null;

        $result = $service->save($this->owner(), $this->account, auth()->user(), $record);
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('bankAccountModal-'.$this->getId())->close();
        unset($this->accounts);

        return $this->respondSuccess(__('Bank account saved.'));
    }

    public function delete(int $id): bool
    {
        $record = $this->accounts->firstWhere('id', $id) ?? abort(404);

        $reason = app(BankAccountService::class)->delete($this->owner(), $record, auth()->user());
        $this->respondError(__($reason ?? ''), $reason !== null);

        unset($this->accounts);

        return $this->respondSuccess(__('Bank account removed.'));
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:text>{{ __('Payers are shown one account: the one for what they are paying, or else the general one.') }}</flux:text>
        @if ($this->canManage)
            <flux:button variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add account') }}</flux:button>
        @endif
    </div>

    <div class="divide-y divide-slate-200 rounded-lg border border-slate-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($this->accounts as $item)
            <div class="flex flex-wrap items-center justify-between gap-3 p-3" wire:key="bank-{{ $item->id }}">
                <div class="min-w-0">
                    <p class="font-medium">{{ $item->bank_name }} · <span class="tabular-nums">{{ $item->account_number }}</span></p>
                    <p class="text-xs text-slate-500">{{ $item->account_name }} · {{ $item->purposeLabel() }}@if ($item->note) · {{ $item->note }}@endif</p>
                </div>
                <div class="flex items-center gap-2">
                    <x-parish.status :enum="$item->status" />
                    @if ($this->canManage)
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $item->id }})" :aria-label="__('Edit')" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $item->id }})" wire:confirm="{{ __('Remove this account? Switch it off instead while transfers into it are still being checked.') }}" :aria-label="__('Remove')" />
                    @endif
                </div>
            </div>
        @empty
            <p class="p-4 text-sm text-slate-500">{{ __('No bank accounts yet. Bank transfer is not offered until one is added.') }}</p>
        @endforelse
    </div>

    <flux:modal :name="'bankAccountModal-'.$this->getId()" class="md:w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit bank account') : __('Add bank account') }}</flux:heading>
            <flux:input wire:model="account.bank_name" :label="__('Bank')" badge="required" :placeholder="__('e.g. First Bank')" />
            <flux:input wire:model="account.account_name" :label="__('Account name')" badge="required" :placeholder="__('As it appears on the account')" />
            <flux:input wire:model="account.account_number" :label="__('Account number')" badge="required" :placeholder="__('10-digit account number')" />
            <flux:select wire:model="account.purpose" :label="__('For')">
                <flux:select.option value="">{{ __('General - anything without its own account') }}</flux:select.option>
                @foreach ($this->purposes as $purpose)
                    <flux:select.option :value="$purpose->value">{{ $purpose->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="account.note" :label="__('Note (optional)')" :placeholder="__('e.g. Use your name as the narration')" />
            <flux:switch wire:model="account.status" :label="__('Offered to payers')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
