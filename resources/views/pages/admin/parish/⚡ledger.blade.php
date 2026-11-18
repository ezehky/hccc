<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusTransaction;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionViaEnum;
use App\Models\Transaction;
use App\Services\ActivityLogService;
use App\Services\ParishPaymentService;
use App\Services\ReceiptService;
use App\Traits\WithGateProps;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The parish ledger: every parish receipt in one place, whatever it was for
 * and however it arrived.
 *
 * Reports filter on received date, not entry date. Verified gross, refunds and
 * net are separate figures; pending, rejected and failed money never appears
 * in them; and every total is per currency. Purposes are summed from
 * allocations, payments are counted from the ledger, so a split payment is
 * neither counted twice nor lost.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $until = '';

    #[Url]
    public string $purpose = '';

    #[Url]
    public string $method = '';

    #[Url]
    public string $state = '';

    public function mount(): void
    {
        kSetSiteTitle('finance', 'ledger');
        $this->setPageGate('finance.ledger');

        $this->from = $this->from ?: kParishNow()->startOfMonth()->toDateString();
        $this->until = $this->until ?: kParishNow()->toDateString();
    }

    protected function ledgerQuery()
    {
        return Transaction::query()
            ->where(fn ($query) => $query->whereIn('transaction_group', TransactionGroupEnum::parishPurposes())->orWhere('transaction_group', TransactionGroupEnum::REFUND))
            ->when($this->from, fn ($query) => $query->whereDate(\DB::raw('coalesce(received_at, created_at)'), '>=', $this->from))
            ->when($this->until, fn ($query) => $query->whereDate(\DB::raw('coalesce(received_at, created_at)'), '<=', $this->until))
            ->when($this->purpose, fn ($query) => $query->whereHas('allocations', fn ($inner) => $inner->where('allocation_group', $this->purpose)))
            ->when($this->method, fn ($query) => $query->where('via', $this->method))
            ->when($this->state !== '', fn ($query) => $query->where('status', (int) $this->state));
    }

    #[Computed]
    public function payments()
    {
        return $this->ledgerQuery()->with(['allocations', 'receipt', 'recordedBy:id,name', 'verifiedBy:id,name'])->newestFirst()->paginate(25);
    }

    #[Computed]
    public function totals(): array
    {
        return app(ParishPaymentService::class)->totals($this->from ?: null, $this->until ?: null);
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['from', 'until', 'purpose', 'method', 'state'], true)) {
            $this->resetPage();
            unset($this->totals);
        }
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // ACTIONS

    public function verify(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->respondError(__('Verifying money needs transfer-verification access.'), ! kGate('finance.transfers', GateAccessEnum::MODIFY));

        $transaction = Transaction::query()->findOrFail($id);

        // Two pairs of eyes: whoever keyed it in does not verify it.
        $this->respondError(__('Somebody other than the person who entered it must verify it.'), $transaction->recorded_by === auth()->id());

        $reason = app(ParishPaymentService::class)->verifyManual($transaction, auth()->user());
        $this->respondError($reason ?? '', $reason !== null);

        unset($this->payments, $this->totals);

        return $this->respondSuccess(__('Payment verified and receipted.'));
    }

    public function issueReceipt(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $receipt = app(ReceiptService::class)->issue(Transaction::query()->findOrFail($id), auth()->user());
        $this->respondError(__('A receipt can only be issued for a verified payment.'), ! $receipt);

        unset($this->payments);

        return $this->respondSuccess(__('Receipt :number issued.', ['number' => $receipt->number]));
    }

    /**
     * CSV of the current filter, one row per allocation. Cells that a
     * spreadsheet would read as a formula are neutralised, and the export is
     * logged.
     */
    public function export(): StreamedResponse
    {
        $this->checkGate(GateAccessEnum::FULL, __('Exporting the ledger needs full finance access.'));

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::EXPORT, " parish ledger {$this->from} to {$this->until}");

        $rows = $this->ledgerQuery()->with('allocations')->newestFirst()->get();
        $safe = fn ($value) => \is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['reference', 'received_at', 'payer', 'method', 'status', 'currency', 'payment_amount', 'purpose', 'share_amount', 'society', 'zone', 'external_reference']);

            foreach ($rows as $payment) {
                foreach ($payment->allocations->whenEmpty(fn () => collect([null])) as $share) {
                    fputcsv($out, array_map($safe, [
                        $payment->reference,
                        $payment->received_at?->setTimezone(kParishTimezone())->toDateString(),
                        $payment->payerName(),
                        $payment->via->label(),
                        $payment->status->label(),
                        $payment->currency,
                        (float) $payment->amount,
                        $share?->allocation_group->label() ?? $payment->transaction_group->label(),
                        $share ? (float) $share->amount : (float) $payment->amount,
                        $share?->society_name,
                        $share?->zone_name,
                        $payment->external_reference,
                    ]));
                }
            }

            fclose($out);
        }, 'parish-ledger-'.$this->from.'-'.$this->until.'.csv', ['Content-Type' => 'text/csv']);
    }

};
?>

<div class="space-y-6">
    {{-- Report --}}
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @forelse ($this->totals as $currency => $figures)
            <flux:card class="space-y-1">
                <flux:text class="text-sm">{{ __('Verified gross') }} · {{ $currency }}</flux:text>
                <p class="font-heading text-2xl font-bold tabular-nums">{{ number_format($figures['gross'], 2) }}</p>
                <flux:text class="text-xs">{{ trans_choice(':count payment|:count payments', $figures['payments']) }}</flux:text>
            </flux:card>
            <flux:card class="space-y-1">
                <flux:text class="text-sm">{{ __('Refunds') }} · {{ $currency }}</flux:text>
                <p class="font-heading text-2xl font-bold tabular-nums">{{ number_format($figures['refunds'], 2) }}</p>
            </flux:card>
            <flux:card class="space-y-1">
                <flux:text class="text-sm">{{ __('Net') }} · {{ $currency }}</flux:text>
                <p class="font-heading text-2xl font-bold tabular-nums">{{ number_format($figures['net'], 2) }}</p>
            </flux:card>
            <flux:card class="space-y-1">
                <flux:text class="text-sm">{{ __('By purpose') }}</flux:text>
                @foreach ($figures['purposes'] as $purpose => $amount)
                    <p class="flex justify-between text-sm"><span>{{ TransactionGroupEnum::tryFrom($purpose)?->label() ?? $purpose }}</span><span class="tabular-nums">{{ number_format($amount, 2) }}</span></p>
                @endforeach
            </flux:card>
        @empty
            <flux:card class="md:col-span-2 xl:col-span-4"><flux:text>{{ __('No verified receipts in this period.') }}</flux:text></flux:card>
        @endforelse
    </div>

    {{-- Filters --}}
    <flux:card class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <flux:input type="date" wire:model.live="from" :label="__('Received from')" />
            <flux:input type="date" wire:model.live="until" :label="__('Until')" />
            <flux:select wire:model.live="purpose" :label="__('Purpose')">
                <flux:select.option value="">{{ __('All') }}</flux:select.option>
                @foreach (TransactionGroupEnum::parishPurposes() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="method" :label="__('Method')">
                <flux:select.option value="">{{ __('All') }}</flux:select.option>
                @foreach ([TransactionViaEnum::PAYMENT_GATEWAY, ...TransactionViaEnum::manualMethods()] as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="state" :label="__('Status')">
                <flux:select.option value="">{{ __('All') }}</flux:select.option>
                @foreach ([StatusTransaction::CONFIRMED, StatusTransaction::QUEUED, StatusTransaction::PROCESSING, StatusTransaction::FAILED, StatusTransaction::CONFIRMED_BUT_NOT_LOGGED] as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
            </flux:select>
            <div class="flex items-end gap-2">
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" :href="route('admin.finance.ledger.create')" wire:navigate>{{ __('Record') }}</x-dashboard.gate.button>
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateFull" icon="arrow-down-tray" wire:click="export">{{ __('CSV') }}</x-dashboard.gate.button>
            </div>
        </div>

        <flux:table :paginate="$this->payments">
            <flux:table.columns>
                <flux:table.column>{{ __('Received') }}</flux:table.column>
                <flux:table.column>{{ __('Payer') }}</flux:table.column>
                <flux:table.column>{{ __('For') }}</flux:table.column>
                <flux:table.column>{{ __('Method') }}</flux:table.column>
                <flux:table.column>{{ __('Amount') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Receipt') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->payments as $payment)
                    <flux:table.row wire:key="payment-{{ $payment->id }}">
                        <flux:table.cell class="whitespace-nowrap text-sm">{{ ($payment->received_at ?? $payment->created_at)->setTimezone(kParishTimezone())->format('j M Y') }}<span class="block text-xs text-slate-500 tabular-nums">{{ $payment->reference }}</span></flux:table.cell>
                        <flux:table.cell>{{ $payment->payerName() }}</flux:table.cell>
                        <flux:table.cell class="text-sm">
                            @forelse ($payment->allocations as $share)
                                <span class="block">{{ $share->allocation_group->label() }} @if ($payment->allocations->count() > 1)<span class="text-slate-500 tabular-nums">({{ number_format((float) $share->amount, 2) }})</span>@endif @if ($share->society_name || $share->zone_name)<span class="text-xs text-slate-500">· {{ collect([$share->society_name, $share->zone_name])->filter()->implode(' / ') }}</span>@endif</span>
                            @empty
                                {{ $payment->transaction_group->label() }}
                            @endforelse
                        </flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $payment->via->label() }}@if ($payment->recordedBy)<span class="block text-xs text-slate-500">{{ __('by :name', ['name' => $payment->recordedBy->name]) }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $payment->transaction_group->isRefund() ? '−' : '' }}{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$payment->status->color()">{{ $payment->status->isConfirmed() ? __('Verified') : $payment->status->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell>
                            @if ($payment->receipt)
                                <a href="{{ route('admin.finance.receipt', $payment->receipt) }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $payment->receipt->number }}</a>
                            @elseif ($payment->status->isConfirmed() && ! $payment->transaction_group->isRefund())
                                <span class="text-xs text-amber-700">{{ __('Pending') }}</span>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            @if (($payment->isManualEntry() && $payment->status->isQueued()) || ($payment->status->isConfirmed() && ! $payment->receipt && ! $payment->transaction_group->isRefund()))
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                    <flux:menu>
                                        @if ($payment->isManualEntry() && $payment->status->isQueued())
                                            <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="check-badge" wire:click="verify({{ $payment->id }})">{{ __('Verify') }}</x-dashboard.gate.menu-item>
                                        @endif
                                        @if ($payment->status->isConfirmed() && ! $payment->receipt)
                                            <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="document-text" wire:click="issueReceipt({{ $payment->id }})">{{ __('Issue receipt') }}</x-dashboard.gate.menu-item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="8" class="text-center text-slate-500">{{ __('No payments match.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

</div>
