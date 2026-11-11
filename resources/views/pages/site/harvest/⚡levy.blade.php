<?php

use App\Enums\TransactionGroupEnum;
use App\Models\BankAccount;
use App\Models\HarvestYear;
use App\Models\Society;
use App\Models\Transaction;
use App\Models\Zone;
use App\Services\ParishPaymentService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Pay a harvest levy or make a harvest contribution.
 *
 * The society and zone chosen here are frozen onto the payment's allocation by
 * id and by name, so this year's report still reads correctly after either is
 * renamed. Nobody is described as owing anything here: what a society was
 * assessed for is a staff matter, and individual balances are never published.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithFileUploads, WithFormResponseMessage;

    public HarvestYear $harvest;

    public ?int $society_id = null;

    public ?int $zone_id = null;

    public ?string $amount = null;

    public string $method = '';

    public $evidence = null;

    public string $transfer_date = '';

    public string $transfer_reference = '';

    public function mount(int $harvestYear): void
    {
        $this->harvest = HarvestYear::query()->active()->where('year', $harvestYear)->firstOrFail();

        kSetSiteTitle('support', 'harvest-levy');
    }

    #[Computed]
    public function societies(): Collection
    {
        return Society::query()->societiesOnly()->active()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get(['id', 'name']);
    }

    #[Computed]
    public function vendors(): array
    {
        // Only the vendors holding the harvest committee's split account, when
        // it keeps one.
        return app(ParishPaymentService::class)->vendorsFor(TransactionGroupEnum::HARVEST_LEVY, [['allocatable' => $this->harvest]]);
    }

    #[Computed]
    public function transferAccount(): ?BankAccount
    {
        return app(ParishPaymentService::class)->transferAccountFor(TransactionGroupEnum::HARVEST_LEVY, [['allocatable' => $this->harvest]]);
    }

    protected function rules(): array
    {
        return [
            'society_id' => ['nullable', Rule::exists(Society::class, 'id')],
            'zone_id' => ['nullable', Rule::exists(Zone::class, 'id')],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'method' => ['required', 'string'],
            'evidence' => [Rule::requiredIf(fn () => $this->method === 'transfer'), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['society_id' => 'society', 'zone_id' => 'zone', 'evidence' => 'transfer slip'];
    }

    public function pay(): mixed
    {
        if (! auth()->check()) {
            session()->put('url.intended', route('harvest.levy', $this->harvest->year));

            return $this->redirectRoute('login', navigate: true);
        }

        $this->respondError(__('Payments for this harvest are closed.'), ! $this->harvest->acceptsPayments());

        $this->validate();

        $result = app(ParishPaymentService::class)->give(
            auth()->user(),
            (float) $this->amount,
            [[
                'group' => TransactionGroupEnum::HARVEST_LEVY,
                'amount' => (float) $this->amount,
                'allocatable' => $this->harvest,
                'harvest_year_id' => $this->harvest->id,
                'society_id' => $this->society_id,
                'zone_id' => $this->zone_id,
            ]],
            $this->method,
            $this->evidence,
            ['date' => $this->transfer_date ?: null, 'reference' => $this->transfer_reference ?: null],
            $this->harvest,
            "Harvest {$this->harvest->year} levy",
        );

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        /** @var Transaction $result */
        if ($result->gateway?->gateway_url) {
            return $this->redirect($result->gateway->gateway_url);
        }

        session()->flash('status', __('Transfer submitted — awaiting verification. Your receipt will be issued once the parish confirms the money has arrived.'));

        return $this->redirectRoute('user.transactions', navigate: true);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Harvest :year', ['year' => $harvest->year])" :title="__('Harvest levy & contribution')" :crumbs="[__('Harvest') => route('harvest.year', $harvest->year)]">
        {{ __('Pay your society or zone levy, or make a personal contribution to the harvest.') }}
        @auth
            <x-slot:actions>
                <flux:button :href="route('user.transactions')" icon="receipt-percent" wire:navigate>{{ __('My payments') }}</flux:button>
            </x-slot:actions>
        @endauth
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        @if (! $harvest->acceptsPayments())
            <x-parish.empty icon="lock-closed" :title="__('Payments for this harvest are closed')" />
        @else
            <form wire:submit="pay" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                @guest
                    <flux:callout icon="user-circle">{{ __('You will be asked to sign in before paying, so your receipt can be kept on your account.') }}</flux:callout>
                @endguest

                @if ($harvest->levy_guidance)
                    <p class="text-sm whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $harvest->levy_guidance }}</p>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="society_id" :label="__('Society')" :description="__('The society this payment counts towards, if any.')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($this->societies as $society)
                            <flux:select.option :value="$society->id">{{ $society->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="zone_id" :label="__('Zone')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($this->zones as $zone)
                            <flux:select.option :value="$zone->id">{{ $zone->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:input type="number" step="0.01" wire:model.live.debounce.400ms="amount" :label="__('Amount')" class="max-w-xs" badge="required" />

                <x-parish.payment-fields :vendors="$this->vendors" :account="$this->transferAccount" :amount="(float) $amount" :method="$method" />

                <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-white/5">
                    <flux:button type="submit" variant="primary" icon="heart" wire:loading.attr="disabled" wire:target="pay, evidence">
                        {{ $method === 'transfer' ? __('Submit transfer') : __('Pay') }}
                    </flux:button>
                </div>
            </form>
        @endif
    </div>
</div>
