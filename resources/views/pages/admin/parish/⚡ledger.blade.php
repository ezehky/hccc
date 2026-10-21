<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusTransaction;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionViaEnum;
use App\Enums\UserTypeEnum;
use App\Models\HarvestYear;
use App\Models\Project;
use App\Models\Society;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\ParishPaymentService;
use App\Services\ReceiptService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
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

    // Manual entry
    /** @var array<string, mixed> */
    public array $entry = [];

    /** @var array<int, array<string, mixed>> */
    public array $shares = [];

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

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->orderBy('name')->get(['id', 'name']),
            'zones' => Zone::query()->orderBy('name')->get(['id', 'name']),
            'years' => HarvestYear::query()->orderByDesc('year')->get(['id', 'year']),
            'projects' => Project::query()->orderBy('title')->get(['id', 'title']),
        ];
    }

    #[Computed]
    public function canVerify(): bool
    {
        return kGate('finance.transfers', GateAccessEnum::MODIFY);
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['from', 'until', 'purpose', 'method', 'state'], true)) {
            $this->resetPage();
            unset($this->totals);
        }
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // MANUAL ENTRY

    public function newEntry(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->resetValidation();
        $this->entry = ['payer_name' => '', 'payer_email' => '', 'payer_phone' => '', 'method' => TransactionViaEnum::CASH->value, 'amount' => null, 'received_at' => kParishNow()->toDateString(), 'reference' => '', 'verify' => true];
        $this->shares = [$this->blankShare()];

        Flux::modal('entryModal')->show();
    }

    public function addShare(): void
    {
        $this->shares[] = $this->blankShare();
    }

    public function removeShare(int $index): void
    {
        unset($this->shares[$index]);
        $this->shares = array_values($this->shares);
    }

    public function saveEntry(): bool
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->validate([
            'entry.payer_name' => ['required', 'string', 'max:190'],
            'entry.payer_email' => ['nullable', 'email'],
            'entry.method' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionViaEnum::manualMethods()))],
            'entry.amount' => ['required', 'numeric', 'min:0.01'],
            'entry.received_at' => ['required', 'date', 'before_or_equal:today'],
            'entry.reference' => ['nullable', 'string', 'max:120'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*.group' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionGroupEnum::parishPurposes()))],
            'shares.*.amount' => ['required', 'numeric', 'min:0.01'],
        ], [], ['entry.payer_name' => 'payer', 'entry.amount' => 'amount', 'shares.*.group' => 'purpose', 'shares.*.amount' => 'share']);

        // A Mass offering belongs to a booking; it is entered from the Mass
        // bookings screen so the intention and its Masses exist.
        $this->respondError(__('Enter Mass offerings from Mass bookings, so the intention is recorded with them.'), collect($this->shares)->contains('group', TransactionGroupEnum::MASS_OFFERING->value));

        $allocations = collect($this->shares)->map(fn ($share) => [
            'group' => TransactionGroupEnum::from($share['group']),
            'amount' => (float) $share['amount'],
            'allocatable' => match ($share['group']) {
                'project' => filled($share['project_id'] ?? null) ? Project::query()->find($share['project_id']) : null,
                'harvest-levy' => filled($share['harvest_year_id'] ?? null) ? HarvestYear::query()->find($share['harvest_year_id']) : null,
                default => null,
            },
            'harvest_year_id' => $share['group'] === 'harvest-levy' ? ($share['harvest_year_id'] ?: null) : null,
            'society_id' => $share['society_id'] ?: null,
            'zone_id' => $share['zone_id'] ?: null,
        ])->all();

        $verify = (bool) $this->entry['verify'] && $this->canVerify;

        $owner = filled($this->entry['payer_email'])
            ? User::query()->where('email', $this->entry['payer_email'])->where('user_type', UserTypeEnum::USER)->first()
            : null;

        $result = app(ParishPaymentService::class)->recordManual(
            ['name' => $this->entry['payer_name'], 'email' => $this->entry['payer_email'] ?: null, 'phone' => $this->entry['payer_phone'] ?: null],
            TransactionViaEnum::from($this->entry['method']),
            (float) $this->entry['amount'],
            $allocations,
            auth()->user(),
            $verify,
            $this->entry['received_at'],
            $this->entry['reference'] ?: null,
            $owner,
        );

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        Flux::modal('entryModal')->close();
        unset($this->payments, $this->totals);

        return $this->respondSuccess($verify ? __('Payment recorded and receipted.') : __('Payment recorded; it waits for verification.'));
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

    /**
     * @return array<string, mixed>
     */
    protected function blankShare(): array
    {
        return ['group' => TransactionGroupEnum::DONATION->value, 'amount' => null, 'project_id' => null, 'harvest_year_id' => null, 'society_id' => null, 'zone_id' => null];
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
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="newEntry">{{ __('Record') }}</x-dashboard.gate.button>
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
                                <a href="{{ route('admin.finance.receipt', $payment->receipt) }}" wire:navigate class="text-sm font-medium text-lime-700 hover:underline dark:text-lime-300">{{ $payment->receipt->number }}</a>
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

    <flux:modal name="entryModal" class="md:w-3xl">
        <form wire:submit="saveEntry" class="space-y-4">
            <flux:heading size="lg">{{ __('Record a payment received') }}</flux:heading>
            <flux:text>{{ __('Tithes, donations, levies and project gifts received at the office. Shares must add up exactly to the amount received.') }}</flux:text>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="entry.payer_name" :label="__('Payer')" badge="required" :placeholder="__('Full name of the payer')" />
                <flux:input type="email" wire:model="entry.payer_email" :label="__('Email (links to account)')" :placeholder="__('name@example.com')" />
                <flux:input wire:model="entry.payer_phone" :label="__('Phone')" :placeholder="__('e.g. 0803 000 0000')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-4">
                <flux:select wire:model="entry.method" :label="__('Method')">
                    @foreach (TransactionViaEnum::manualMethods() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="entry.amount" :label="__('Amount')" />
                <flux:input type="date" wire:model="entry.received_at" :label="__('Received on')" />
                <flux:input wire:model="entry.reference" :label="__('Reference')" :placeholder="__('Slip, teller or POS reference')" />
            </div>

            <div class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-white/10">
                <div class="flex items-center justify-between"><flux:heading size="md">{{ __('What it is for') }}</flux:heading><flux:button size="sm" type="button" icon="plus" wire:click="addShare">{{ __('Split') }}</flux:button></div>
                @foreach ($shares as $index => $share)
                    <div class="grid gap-3 sm:grid-cols-6" wire:key="share-{{ $index }}">
                        <flux:select wire:model.live="shares.{{ $index }}.group" class="sm:col-span-2">
                            @foreach (TransactionGroupEnum::parishPurposes() as $case)
                                @continue($case->isMassOffering())
                                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <x-form.money-field wire:model="shares.{{ $index }}.amount" />
                        @if (($share['group'] ?? '') === 'project')
                            <flux:select wire:model="shares.{{ $index }}.project_id" class="sm:col-span-2">
                                <flux:select.option value="">{{ __('Project…') }}</flux:select.option>
                                @foreach ($this->options['projects'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                            </flux:select>
                        @elseif (($share['group'] ?? '') === 'harvest-levy')
                            <flux:select wire:model="shares.{{ $index }}.harvest_year_id">
                                <flux:select.option value="">{{ __('Year…') }}</flux:select.option>
                                @foreach ($this->options['years'] as $item)<flux:select.option :value="$item->id">{{ $item->year }}</flux:select.option>@endforeach
                            </flux:select>
                            <flux:select wire:model="shares.{{ $index }}.society_id">
                                <flux:select.option value="">{{ __('Society…') }}</flux:select.option>
                                @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                            </flux:select>
                        @else
                            <span class="sm:col-span-2"></span>
                        @endif
                        <div class="flex items-center justify-end">
                            @if (count($shares) > 1)<flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeShare({{ $index }})" />@endif
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($this->canVerify)
                <flux:switch wire:model="entry.verify" :label="__('I have confirmed this money was received')" :description="__('Leave off to have another member of staff verify it.')" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Record payment') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
