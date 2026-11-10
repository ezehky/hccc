<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\PaymentVendorEnum;
use App\Models\PaymentSubaccount;
use App\Services\ActivityLogService;
use App\Services\Payment\PaymentSubaccountService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Split accounts: where a card payment for a collection is shared with the
 * society, harvest committee or office that collection belongs to. The
 * provider pays each its share straight into its own bank account and the rest
 * to the parish's main account.
 *
 * A payment finds its split the way a transfer finds its bank account - the
 * holder's split for the purpose, else the holder's general split, else the
 * parish's split for the purpose. With none, the whole payment goes to the
 * main account.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $vendorFilter = '';

    /** The subaccount the delete dialog is about. */
    public ?int $targetId = null;

    public function mount(): void
    {
        kSetSiteTitle('finance', 'subaccounts');
        $this->setPageGate('finance.subaccounts');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedVendorFilter(): void
    {
        $this->resetPage();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // READS

    #[Computed]
    public function subaccounts()
    {
        return PaymentSubaccount::query()
            ->with('owner')
            ->withCount('gateways')
            ->when($this->vendorFilter !== '', fn (Builder $query) => $query->where('vendor', $this->vendorFilter))
            ->when($this->search !== '', fn (Builder $query) => $query->searchMacro(['business_name', 'subaccount_code', 'account_number', 'account_name'], $this->search))
            ->alphabetical()
            ->paginate(20);
    }

    /**
     * @return array<int, PaymentVendorEnum>
     */
    #[Computed]
    public function vendors(): array
    {
        return PaymentVendorEnum::subaccountVendors();
    }

    #[Computed]
    public function anyConfigured(): bool
    {
        return collect($this->vendors)->contains(fn (PaymentVendorEnum $vendor) => $vendor->isConfigured());
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // ACTIONS

    public function create(): mixed
    {
        $this->checkGate(GateAccessEnum::CREATE);

        return $this->redirectRoute('admin.finance.subaccounts.create', navigate: true);
    }

    public function edit(int $subaccountId): mixed
    {
        $this->checkGate();

        return $this->redirectRoute('admin.finance.subaccounts.edit', ['subaccount' => $subaccountId], navigate: true);
    }

    public function confirmDelete(int $subaccountId): void
    {
        $this->checkGate(GateAccessEnum::FULL, 'You do not have delete access to split accounts.');

        $this->targetId = $subaccountId;

        Flux::modal('deleteSubaccountModal')->show();
    }

    public function delete(): bool
    {
        $this->checkGate(GateAccessEnum::FULL);

        $subaccount = PaymentSubaccount::query()->whereKey($this->targetId)->first();

        abort_unless((bool) $subaccount, 404);

        $this->respondError(
            'Payments have been split with this account, so it stays on file. Switch it off instead.',
            app(PaymentSubaccountService::class)->isUsed($subaccount),
        );

        $subaccount->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, " split account: {$subaccount->label()}", model: $subaccount);

        $this->reset('targetId');
        unset($this->subaccounts);

        Flux::modal('deleteSubaccountModal')->close();

        return $this->respondSuccess('Split account removed from this site.');
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <flux:heading level="2" size="lg">{{ __('Split accounts') }}</flux:heading>
                <flux:text class="mt-1">
                    {{ __('Card payments for a collection with a split account are shared with it: the provider pays its share into its own bank account and the rest into the parish’s main account. A collection with none is paid wholly to the main account.') }}
                </flux:text>
            </div>

            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">
                {{ __('New split account') }}
            </x-dashboard.gate.button>
        </div>

        @unless ($this->anyConfigured)
            <flux:callout color="sky" icon="information-circle">
                <flux:callout.text>
                    {{ __('No provider that splits payments has its keys set. :vendors can; set one in the environment and it is offered here.', ['vendors' => collect($this->vendors)->map(fn ($vendor) => $vendor->label())->join(', ', ' and ')]) }}
                </flux:callout.text>
            </flux:callout>
        @endunless

        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('e.g. CWO, ACCT_8f3k or 0123')" class="sm:max-w-sm" />

            <flux:select wire:model.live="vendorFilter" class="sm:max-w-48">
                <flux:select.option value="">{{ __('All providers') }}</flux:select.option>
                @foreach ($this->vendors as $vendor)
                    <flux:select.option value="{{ $vendor->value }}">{{ $vendor->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($this->subaccounts->isEmpty())
            <x-dashboard.workspace-no-record
                icon="building-library"
                :label="__('No split accounts yet')"
                :text="__('Add one, and card payments for its collection are shared with it.')"
            />
        @else
            <flux:table :paginate="$this->subaccounts">
                <flux:table.columns>
                    <flux:table.column>{{ __('Payee') }}</flux:table.column>
                    <flux:table.column>{{ __('Collection') }}</flux:table.column>
                    <flux:table.column>{{ __('Settles to') }}</flux:table.column>
                    <flux:table.column>{{ __('Split') }}</flux:table.column>
                    <flux:table.column>{{ __('Payments') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->subaccounts as $subaccount)
                        <flux:table.row wire:key="subaccount-{{ $subaccount->id }}">
                            <flux:table.cell>
                                <p class="font-medium text-slate-950 dark:text-white">{{ $subaccount->business_name }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ $subaccount->vendor->label() }} · <span class="font-mono">{{ $subaccount->subaccount_code }}</span>
                                </p>
                            </flux:table.cell>
                            <flux:table.cell>
                                <p>{{ app(PaymentSubaccountService::class)->holderLabel($subaccount->owner) }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $subaccount->purposeLabel() }}</p>
                            </flux:table.cell>
                            <flux:table.cell>
                                <p>{{ $subaccount->account_name ?? '—' }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $subaccount->bank_name ?? $subaccount->bank_code }} · {{ $subaccount->maskedAccountNumber() }}</p>
                            </flux:table.cell>
                            <flux:table.cell class="tabular-nums">
                                <p>{{ __('Payee :share%', ['share' => kMoney($subaccount->subaccountPercentage())]) }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Main account :share%', ['share' => kMoney($subaccount->platform_percentage)]) }}</p>
                            </flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $subaccount->gateways_count }}</flux:table.cell>
                            <flux:table.cell><x-util.e-badge :enum="$subaccount->status" /></flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $subaccount->id }})">
                                            {{ __('Edit') }}
                                        </x-dashboard.gate.menu-item>
                                        @if ($subaccount->gateways_count === 0)
                                            <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $subaccount->id }})">
                                                {{ __('Delete') }}
                                            </x-dashboard.gate.menu-item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>

    <x-dashboard.confirm-modal
        name="deleteSubaccountModal"
        :title="__('Delete this split account?')"
        icon="trash"
        :confirm="__('Delete it')"
        confirm-icon="trash"
        :cancel="__('Keep it')"
        wire:click="delete"
    >
        {{ __('It is removed from this site only - the provider keeps its copy, which can be switched off from the provider’s dashboard. One that payments were split with stays on file.') }}
    </x-dashboard.confirm-modal>
</div>
