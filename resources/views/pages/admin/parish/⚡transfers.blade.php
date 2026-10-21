<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusTransferReview;
use App\Models\TransactionEvidence;
use App\Services\ParishPaymentService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Transfer review. A slip is a claim, not money: the reviewer checks the bank
 * statement, compares the amount claimed with the amount expected, and only
 * then approves. Approval verifies the payment; rejection needs a reason and
 * leaves the payer able to send a corrected slip.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $show = 'pending';

    public ?int $reviewId = null;

    public string $note = '';

    public function mount(): void
    {
        kSetSiteTitle('finance', 'transfers');
        $this->setPageGate('finance.transfers');
    }

    #[Computed]
    public function slips()
    {
        return TransactionEvidence::query()
            ->when($this->show === 'pending', fn ($query) => $query->where('review_status', StatusTransferReview::PENDING))
            ->with(['transaction.allocations', 'transaction.user:id,name,email', 'transaction.evidence', 'reviewedBy:id,name'])
            ->when($this->show === 'pending', fn ($query) => $query->oldest('id'), fn ($query) => $query->latest('id'))
            ->paginate(20);
    }

    #[Computed]
    public function reviewing(): ?TransactionEvidence
    {
        return $this->reviewId ? TransactionEvidence::query()->with('transaction.allocations', 'transaction.evidence')->find($this->reviewId) : null;
    }

    public function open(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->reviewId = $id;
        $this->reset('note');
        $this->resetValidation();

        Flux::modal('reviewModal')->show();
    }

    public function decide(bool $approve): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY, __('You do not have access to verify transfers.'));

        $reason = app(ParishPaymentService::class)->reviewTransfer($this->reviewing, $approve, auth()->user(), $this->note ?: null);

        $this->respondError($reason ?? '', $reason !== null, field: $approve ? '' : 'note');

        Flux::modal('reviewModal')->close();
        unset($this->slips);

        return $this->respondSuccess($approve ? __('Payment verified. Receipt issued.') : __('Transfer rejected. The payer can see your reason.'));
    }
};
?>

<div class="space-y-6">
    <flux:radio.group wire:model.live="show" variant="segmented" class="max-w-xs">
        <flux:radio value="pending" :label="__('Waiting')" />
        <flux:radio value="all" :label="__('All slips')" />
    </flux:radio.group>

    <flux:card>
        <flux:table :paginate="$this->slips">
            <flux:table.columns>
                <flux:table.column>{{ __('Submitted') }}</flux:table.column>
                <flux:table.column>{{ __('Payer') }}</flux:table.column>
                <flux:table.column>{{ __('For') }}</flux:table.column>
                <flux:table.column>{{ __('Expected') }}</flux:table.column>
                <flux:table.column>{{ __('Claimed') }}</flux:table.column>
                <flux:table.column>{{ __('Verdict') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->slips as $slip)
                    @php($mismatch = $slip->claimed_amount !== null && round((float) $slip->claimed_amount, 2) !== round((float) $slip->transaction->amount, 2))
                    <flux:table.row wire:key="slip-{{ $slip->id }}">
                        <flux:table.cell class="whitespace-nowrap text-sm">{{ $slip->created_at->setTimezone(kParishTimezone())->format('j M, g:i a') }}<span class="block text-xs text-slate-500">{{ $slip->transaction->reference }}</span></flux:table.cell>
                        <flux:table.cell>{{ $slip->transaction->payerName() }}@if ($slip->transaction->evidence->count() > 1)<span class="block text-xs text-amber-700">{{ trans_choice(':count earlier slip|:count earlier slips', $slip->transaction->evidence->count() - 1) }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $slip->transaction->allocations->map(fn ($share) => $share->allocation_group->label())->implode(', ') ?: $slip->transaction->transaction_group->label() }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($slip->transaction->amount, convert: false) !!}</flux:table.cell>
                        <flux:table.cell @class(['tabular-nums', 'font-semibold text-red-700' => $mismatch])>{!! $slip->claimed_amount !== null ? kMoneyFormat($slip->claimed_amount, convert: false) : '—' !!}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$slip->review_status" />@if ($slip->reviewedBy)<span class="block text-xs text-slate-500">{{ $slip->reviewedBy->name }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="text-right">
                            @if ($slip->review_status->isPending())
                                <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" wire:click="open({{ $slip->id }})">{{ __('Review') }}</x-dashboard.gate.button>
                            @else
                                <flux:button size="sm" variant="ghost" :href="route('evidence.download', $slip)" icon="arrow-down-tray" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No transfer slips waiting.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="reviewModal" class="md:w-2xl">
        @if ($this->reviewing)
            @php($tx = $this->reviewing->transaction)
            <div class="space-y-4">
                <flux:heading size="lg">{{ __('Review transfer :ref', ['ref' => $tx->reference]) }}</flux:heading>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ __('Payer') }}</dt><dd class="font-medium">{{ $tx->payerName() }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Expected') }}</dt><dd class="font-medium">{!! kMoneyFormat($tx->amount, convert: false) !!}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Claimed on slip') }}</dt><dd class="font-medium">{!! $this->reviewing->claimed_amount !== null ? kMoneyFormat($this->reviewing->claimed_amount, convert: false) : '—' !!}</dd></div>
                    <div><dt class="text-slate-500">{{ __('Transfer date / bank ref') }}</dt><dd class="font-medium">{{ $this->reviewing->transfer_date?->format('j M Y') ?? '—' }} · {{ $this->reviewing->bank_reference ?? '—' }}</dd></div>
                </dl>
                <flux:button :href="route('evidence.download', $this->reviewing)" icon="arrow-down-tray">{{ __('Open the slip') }}</flux:button>
                <flux:callout icon="exclamation-triangle" variant="warning" class="text-sm">{{ __('Approve only after confirming the money on the bank statement. An underpayment or overpayment should be rejected with a reason or resolved with the payer — never approved as it stands.') }}</flux:callout>
                <flux:textarea wire:model="note" :label="__('Reason (required to reject)')" rows="2" :placeholder="__('Why the transfer cannot be confirmed')" />
                <div class="flex justify-end gap-2">
                    <flux:button variant="danger" wire:click="decide(false)">{{ __('Reject') }}</flux:button>
                    <flux:button variant="primary" wire:click="decide(true)">{{ __('Money received — approve') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
