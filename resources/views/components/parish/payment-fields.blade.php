{{--
    How a payer chooses to pay: card through a configured gateway, or a bank
    transfer with a private slip. Rendered inside a Livewire page that owns the
    properties `method`, `evidence`, `transfer_date` and `transfer_reference`.

        <x-parish.payment-fields :vendors="$this->vendors" :account="$this->transferAccount" :amount="$amount" :method="$method" />

    `account` is the one BankAccount the payment goes into, chosen on the page
    through ParishPaymentService::transferAccountFor(). Without one, transfer is
    not offered.

    Cash is never offered: money paid at an office is entered by staff, and a
    public click cannot claim it was received.
--}}
@props([
    'vendors' => [],
    'account' => null,
    'amount' => 0,
    'method' => '',
])

<div class="space-y-4">
    @if (! $vendors && ! $account)
        <flux:callout variant="warning" icon="exclamation-triangle">
            {{ __('Online payment is not available yet. Please pay at the parish or catechist office, where your payment will be recorded for you.') }}
        </flux:callout>
    @else
        <flux:radio.group wire:model.live="method" :label="__('How will you pay?')" variant="cards" class="grid gap-3 sm:grid-cols-2">
            @foreach ($vendors as $vendor)
                <flux:radio :value="$vendor->value" :label="__('Card — :vendor', ['vendor' => $vendor->label()])" :description="__('Pay securely online. Confirmed once the payment is verified.')" />
            @endforeach
            @if ($account)
                <flux:radio value="transfer" :label="__('Bank transfer')" :description="__('Transfer, then attach the slip for the parish to verify.')" />
            @endif
        </flux:radio.group>
        <flux:error name="method" />

        @if ($method === 'transfer')
            <div class="space-y-4 rounded-xl bg-slate-50 p-4 dark:bg-white/5">
                <dl class="grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ __('Bank') }}</dt><dd class="font-medium">{{ $account->bank_name }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Account name') }}</dt><dd class="font-medium">{{ $account->account_name }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Account number') }}</dt><dd class="font-medium tabular-nums">{{ $account->account_number }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Amount') }}</dt><dd class="font-medium">{!! kMoneyFormat((float) $amount, convert: false) !!}</dd></div>
                </dl>
                <x-form.file-field wire:model="evidence" :label="__('Transfer slip')" formats="JPG, PNG or PDF" maxSize="5 MB" accept=".jpg,.jpeg,.png,.pdf" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="date" wire:model="transfer_date" :label="__('Date of transfer')" />
                    <flux:input wire:model="transfer_reference" :label="__('Bank reference (optional)')" />
                </div>
                <p class="text-xs text-slate-500">{{ __('Your slip is private: only you and the parish finance staff can see it. It is checked against the bank statement, so the payment shows as awaiting verification until then.') }}</p>
            </div>
        @endif
    @endif
</div>
