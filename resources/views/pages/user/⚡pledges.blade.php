<?php

use App\Enums\PaymentVendorEnum;
use App\Models\BankAccount;
use App\Models\Pledge;
use App\Models\Transaction;
use App\Services\ParishPaymentService;
use App\Services\PledgeService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A member's own pledges, and paying them off.
 *
 * Only pledges made in this person's own name are listed - a society's or a
 * zone's pledge is redeemed by its officers at the office. Each payment goes
 * through the same give() as any other gift, allocated to the pledge's target
 * with the pledge beside it, so it is receipted, verified and counted exactly
 * like the rest of the ledger.
 */
new class extends Component
{
    use WithFileUploads, WithFormResponseMessage;

    public ?int $pledgeId = null;

    public ?string $amount = null;

    public string $method = '';

    public $evidence = null;

    public string $transfer_date = '';

    public string $transfer_reference = '';

    public function mount(): void
    {
        kSetSiteTitle('pledges');
    }

    #[Computed]
    public function open(): Collection
    {
        return app(PledgeService::class)->openFor(auth()->user());
    }

    #[Computed]
    public function chosen(): ?Pledge
    {
        return $this->open->firstWhere('pledge.id', $this->pledgeId)['pledge'] ?? null;
    }

    #[Computed]
    public function vendors(): array
    {
        if (! $this->chosen) {
            return PaymentVendorEnum::checkoutOptions();
        }

        $service = app(PledgeService::class);

        // Only the vendors holding the split account of what was pledged to,
        // when it keeps one.
        return app(ParishPaymentService::class)->vendorsFor($service->groupFor($this->chosen->pledgeable), [$service->allocationFor($this->chosen, 0)]);
    }

    #[Computed]
    public function transferAccount(): ?BankAccount
    {
        if (! $this->chosen) {
            return null;
        }

        $service = app(PledgeService::class);

        return app(ParishPaymentService::class)->transferAccountFor($service->groupFor($this->chosen->pledgeable), [$service->allocationFor($this->chosen, 0)]);
    }

    public function choose(int $id): void
    {
        $row = $this->open->firstWhere('pledge.id', $id) ?? abort(404);

        $this->pledgeId = $id;
        $this->amount = (string) $row['balance'];
        $this->reset('method', 'evidence', 'transfer_date', 'transfer_reference');
        $this->resetValidation();
        unset($this->chosen, $this->transferAccount);
    }

    protected function rules(): array
    {
        return [
            'pledgeId' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', 'string'],
            'evidence' => [Rule::requiredIf(fn () => $this->method === 'transfer'), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'transfer_date' => ['nullable', 'date', 'before_or_equal:today'],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['evidence' => 'transfer slip', 'method' => 'payment method'];
    }

    public function pay(): mixed
    {
        $this->validate();

        $pledge = $this->chosen ?? abort(404);
        $service = app(PledgeService::class);

        $problem = $service->redemptionProblem($pledge, (float) $this->amount);
        $this->respondError(__($problem ?? ''), $problem !== null, field: 'amount');

        $result = app(ParishPaymentService::class)->give(
            auth()->user(),
            (float) $this->amount,
            [$service->allocationFor($pledge, (float) $this->amount)],
            $this->method,
            $this->evidence,
            ['date' => $this->transfer_date ?: null, 'reference' => $this->transfer_reference ?: null],
            $pledge,
            'Pledge redemption - '.$pledge->targetLabel(),
        );

        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        /** @var Transaction $result */
        if ($result->gateway?->gateway_url) {
            return $this->redirect($result->gateway->gateway_url);
        }

        session()->flash('status', __('Transfer submitted — awaiting verification. It counts against your pledge once the parish confirms the money has arrived.'));

        return $this->redirectRoute('user.transactions', navigate: true);
    }
};
?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl" class="font-heading font-bold">{{ __('My pledges') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Pledges you made in your own name that still have something left to redeem.') }}</flux:text>
    </div>

    @if ($this->open->isEmpty())
        <x-parish.empty icon="hand-raised" :title="__('Nothing left to redeem')">{{ __('A pledge you make is recorded by the parish office and shows here.') }}</x-parish.empty>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($this->open as $row)
                @php($item = $row['pledge'])
                <flux:card class="space-y-3" wire:key="my-pledge-{{ $item->id }}">
                    <div>
                        <p class="font-medium">{{ $item->targetLabel() }}</p>
                        <p class="text-xs text-slate-500">{{ __('Pledged on :date', ['date' => $item->pledged_on->format('j M Y')]) }}@if ($item->due_on) · {{ __('due :date', ['date' => $item->due_on->format('j M Y')]) }}@endif</p>
                    </div>
                    <dl class="grid grid-cols-3 gap-2 text-sm">
                        <div><dt class="text-slate-500">{{ __('Pledged') }}</dt><dd class="font-medium tabular-nums">{!! kMoneyFormat($item->amount, convert: false) !!}</dd></div>
                        <div><dt class="text-slate-500">{{ __('Paid') }}</dt><dd class="font-medium tabular-nums">{!! kMoneyFormat($row['redeemed'], convert: false) !!}</dd></div>
                        <div><dt class="text-slate-500">{{ __('Left') }}</dt><dd class="font-semibold tabular-nums">{!! kMoneyFormat($row['balance'], convert: false) !!}</dd></div>
                    </dl>
                    <flux:button size="sm" :variant="$pledgeId === $item->id ? 'primary' : 'filled'" wire:click="choose({{ $item->id }})">{{ __('Redeem') }}</flux:button>
                </flux:card>
            @endforeach
        </div>

        @if ($this->chosen)
            <flux:card>
                <form wire:submit="pay" class="space-y-5">
                    <flux:heading size="lg">{{ __('Redeem towards :target', ['target' => $this->chosen->targetLabel()]) }}</flux:heading>
                    <x-form.money-field wire:model="amount" :label="__('Amount')" />
                    <x-parish.payment-fields :vendors="$this->vendors" :account="$this->transferAccount" :amount="(float) $amount" :method="$method" />
                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="pay, evidence">{{ $method === 'transfer' ? __('Submit transfer') : __('Pay') }}</flux:button>
                    </div>
                </form>
            </flux:card>
        @endif
    @endif
</div>
