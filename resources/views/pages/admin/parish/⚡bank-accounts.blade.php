<?php

use App\Enums\GateAccessEnum;
use App\Enums\TransactionGroupEnum;
use App\Models\Society;
use App\Services\BankAccountService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The parish's own bank accounts - one general account and any set aside for a
 * purpose, the Mass-offering account among them - with every society's
 * accounts listed beneath for finance to see.
 *
 * Opened by finance staff, or by the catechist's office for the Mass-offering
 * account alone; BankAccountService decides which changes either may make.
 */
new class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('finance', 'bank-accounts');

        abort_unless(
            app(BankAccountService::class)->canManage(auth()->user(), null)
                || app(BankAccountService::class)->canManage(auth()->user(), null, TransactionGroupEnum::MASS_OFFERING)
                || kGate('finance.bank-accounts', GateAccessEnum::VIEW),
            404,
        );
    }

    /**
     * Societies with accounts of their own, for finance to see at a glance.
     */
    #[Computed]
    public function societyAccounts(): Collection
    {
        return Society::query()
            ->whereHas('bankAccounts')
            ->with(['bankAccounts' => fn ($query) => $query->inFlowOrder()])
            ->orderBy('name')
            ->get();
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Parish accounts') }}</flux:heading>
        <livewire:livewire.bank-accounts />
    </flux:card>

    @if ($this->societyAccounts->isNotEmpty())
        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Society accounts') }}</flux:heading>
            <flux:text>{{ __('Kept by each society’s officers from its own page.') }}</flux:text>
            @foreach ($this->societyAccounts as $society)
                <div wire:key="society-accounts-{{ $society->id }}">
                    <p class="text-sm font-medium">{{ $society->name }}</p>
                    <ul class="mt-1 space-y-1 text-sm text-slate-600 dark:text-slate-300">
                        @foreach ($society->bankAccounts as $account)
                            <li>{{ $account->bank_name }} · <span class="tabular-nums">{{ $account->account_number }}</span> · {{ $account->account_name }} · {{ $account->purposeLabel() }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </flux:card>
    @endif
</div>
