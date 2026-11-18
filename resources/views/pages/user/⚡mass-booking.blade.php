<?php

use App\Enums\PaymentVendorEnum;
use App\Enums\StatusTransferReview;
use App\Enums\TransactionGroupEnum;
use App\Models\MassBooking;
use App\Models\Transaction;
use App\Services\MassBookingService;
use App\Services\ParishPaymentService;
use App\Services\Payment\PaymentService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One booking, for the person who made it.
 *
 * The booking's status and the payment's status are shown side by side and
 * never merged: "Transfer submitted — awaiting verification" is not "Mass
 * booking confirmed", and a card redirect is not a payment. The page asks the
 * provider again when a card payment is still processing, so a delayed webhook
 * reads as pending, never as a false failure or a false success.
 */
new class extends Component
{
    use WithFileUploads, WithFormResponseMessage;

    public MassBooking $booking;

    public $evidence = null;

    public string $transfer_date = '';

    public string $transfer_reference = '';

    public string $cancel_reason = '';

    public function mount(MassBooking $booking): void
    {
        // Owner only. Somebody else's reference is a 404, same as a made-up one.
        abort_unless($booking->user_id === auth()->id(), 404);

        $this->booking = $booking;

        kSetSiteTitle('mass-bookings', $booking->reference);
    }

    #[Computed]
    public function transaction(): ?Transaction
    {
        $transaction = $this->booking->transaction()->with(['evidence' => fn ($query) => $query->latest('id'), 'receipt', 'gateway'])->first();

        // Still with the provider: ask again rather than trust a stale row.
        if ($transaction?->status->isProcessing() && $transaction->gateway?->isAutomated()) {
            $result = app(PaymentService::class)->verify($transaction);

            if ($result instanceof Transaction) {
                $this->booking->refresh();

                return $result->load(['evidence', 'receipt', 'gateway']);
            }
        }

        return $transaction;
    }

    #[Computed]
    public function vendors(): array
    {
        return app(ParishPaymentService::class)->vendorsFor(TransactionGroupEnum::MASS_OFFERING);
    }

    protected function rules(): array
    {
        return [
            'evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * A corrected slip after a rejection. The rejected one stays on file.
     */
    public function resubmit(): bool
    {
        $this->validate();

        $reason = app(ParishPaymentService::class)->resubmitEvidence($this->transaction, $this->evidence, [
            'date' => $this->transfer_date ?: null,
            'reference' => $this->transfer_reference ?: null,
        ]);

        $this->respondError($reason ?? '', $reason !== null);

        $this->reset('evidence', 'transfer_date', 'transfer_reference');
        unset($this->transaction);

        return $this->respondSuccess(__('Transfer submitted — awaiting verification.'));
    }

    public function retryCard(string $vendor): mixed
    {
        $case = PaymentVendorEnum::tryFrom($vendor);

        $this->respondError(__('Card payment is not available right now.'), ! $case || ! $case->isAvailable());

        $result = app(MassBookingService::class)->openCheckout($this->booking, $case);

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        return $this->redirect($result->gateway->gateway_url);
    }

    public function requestCancellation(): bool
    {
        $this->validate(['cancel_reason' => ['required', 'string', 'max:300']]);

        $reason = app(MassBookingService::class)->requestCancellation($this->booking, $this->cancel_reason);

        $this->respondError($reason ?? '', $reason !== null);

        Flux::modal('cancelModal')->close();
        $this->booking->refresh();

        return $this->respondSuccess($this->booking->status->isCancelled() ? __('Booking cancelled.') : __('Cancellation requested. The catechist office will be in touch about the offering.'));
    }
};
?>

@php($transaction = $this->transaction)
@php($latestEvidence = $transaction?->evidence->first())

<div class="space-y-6">
    @session('status')
        <flux:callout variant="success" icon="check-circle">{{ $value }}</flux:callout>
    @endsession
    @session('error')
        <flux:callout variant="danger" icon="exclamation-triangle">{{ $value }}</flux:callout>
    @endsession

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <flux:card class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <flux:text class="text-sm">{{ $booking->intentionType->name }} · {{ $booking->reference }}</flux:text>
                        <flux:heading size="lg" class="mt-1 font-heading font-bold">“{{ $booking->intention }}”</flux:heading>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-white/5">
                        <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase">{{ __('Booking') }}</p>
                        <p class="mt-1"><x-parish.status :enum="$booking->status" /></p>
                        @if ($booking->review_note && ! $booking->status->isConfirmed())
                            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $booking->review_note }}</p>
                        @endif
                    </div>
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-white/5">
                        <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase">{{ __('Payment') }}</p>
                        <p class="mt-1 text-sm font-medium">
                            @if ($booking->amount <= 0)
                                {{ __('No offering for this intention') }}
                            @elseif (! $transaction)
                                {{ __('Not paid yet') }}
                            @elseif ($transaction->status->isConfirmed())
                                <span class="text-green-700 dark:text-green-300">{{ __('Payment verified') }}</span>
                            @elseif ($transaction->status->isQueued() && $latestEvidence?->review_status->isRejected())
                                <span class="text-red-700 dark:text-red-300">{{ __('Transfer rejected — see reason') }}</span>
                            @elseif ($transaction->status->isQueued())
                                <span class="text-amber-700 dark:text-amber-300">{{ __('Transfer submitted — awaiting verification') }}</span>
                            @elseif ($transaction->status->isProcessing())
                                <span class="text-amber-700 dark:text-amber-300">{{ __('Waiting for the payment provider to confirm') }}</span>
                            @elseif ($transaction->status->isFailed() || $transaction->status->isCancelled())
                                <span class="text-red-700 dark:text-red-300">{{ __('Payment failed — try again') }}</span>
                            @else
                                {{ $transaction->status->label() }}
                            @endif
                        </p>
                        @if ($booking->amount > 0)
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{!! kMoneyFormat($booking->amount, convert: false) !!}</p>
                        @endif
                    </div>
                </div>
            </flux:card>

            <flux:card>
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Masses') }}</flux:heading>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-white/5">
                    @foreach ($booking->items->sortBy('occurrence.starts_at') as $item)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <span>{{ $item->occurrence->mass_date->format('l j F Y') }}, {{ $item->occurrence->timeAndPlace() }}</span>
                            @if ($item->occurrence->status->isCancelled())
                                <flux:badge size="sm" color="red">{{ __('Mass cancelled') }}</flux:badge>
                            @elseif ($item->occurrence->isMoved())
                                <flux:badge size="sm" color="amber">{{ __('Moved from :time', ['time' => kParishTime($item->occurrence->original_time)]) }}</flux:badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </flux:card>

            {{-- Transfer slips, newest first, with each verdict. --}}
            @if ($transaction?->via->isBankTransfer())
                <flux:card class="space-y-4">
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Transfer slips') }}</flux:heading>
                    @foreach ($transaction->evidence as $slip)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                            <div>
                                <a href="{{ route('evidence.download', $slip) }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ __('Slip submitted :date', ['date' => $slip->created_at->setTimezone(kParishTimezone())->format('j M Y, g:i a')]) }}</a>
                                @if ($slip->review_note)<p class="text-slate-600 dark:text-slate-300">{{ $slip->review_note }}</p>@endif
                            </div>
                            <x-parish.status :enum="$slip->review_status" />
                        </div>
                    @endforeach

                    @if ($transaction->status->isQueued() && $latestEvidence?->review_status->isRejected())
                        <form wire:submit="resubmit" class="space-y-4 border-t border-slate-100 pt-4 dark:border-white/5">
                            <flux:heading size="md">{{ __('Send a corrected slip') }}</flux:heading>
                            <x-form.file-field wire:model="evidence" :label="__('Transfer slip')" formats="JPG, PNG or PDF" maxSize="5 MB" accept=".jpg,.jpeg,.png,.pdf" />
                            <div class="grid gap-4 sm:grid-cols-2">
                                <flux:input type="date" wire:model="transfer_date" :label="__('Date of transfer')" />
                                <flux:input wire:model="transfer_reference" :label="__('Bank reference')" :placeholder="__('As shown on your transfer receipt')" />
                            </div>
                            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="resubmit, evidence">{{ __('Submit slip') }}</flux:button>
                        </form>
                    @endif
                </flux:card>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($transaction?->receipt)
                <flux:card class="space-y-2">
                    <flux:heading size="md">{{ __('Receipt') }}</flux:heading>
                    <flux:button :href="route('user.receipt', $transaction->receipt)" icon="document-text" class="w-full" wire:navigate>{{ $transaction->receipt->number }}</flux:button>
                </flux:card>
            @elseif ($transaction?->status->isConfirmed())
                <flux:callout icon="clock">{{ __('Payment verified. Your receipt is being prepared.') }}</flux:callout>
            @elseif ($transaction?->status->isQueued())
                <flux:callout icon="information-circle">{{ __('This is an acknowledgement of your submission, not a receipt. A receipt is issued once the transfer is verified.') }}</flux:callout>
            @endif

            @if ($booking->status->isAwaitingPayment() && $booking->amount > 0 && ! app(MassBookingService::class)->isLivePayment($transaction) && $this->vendors)
                <flux:card class="space-y-3">
                    <flux:heading size="md">{{ __('Pay the offering') }}</flux:heading>
                    @foreach ($this->vendors as $vendor)
                        <flux:button variant="primary" class="w-full" wire:click="retryCard('{{ $vendor->value }}')">{{ __('Pay by card — :vendor', ['vendor' => $vendor->label()]) }}</flux:button>
                    @endforeach
                    @if ($transaction?->gateway?->failure_reason)
                        <p class="text-xs text-red-700 dark:text-red-300">{{ $transaction->gateway->failure_reason }}</p>
                    @endif
                </flux:card>
            @endif

            @if (in_array($booking->status->value, [1, 2, 3], true))
                <flux:button variant="ghost" icon="x-mark" class="w-full" x-on:click="$flux.modal('cancelModal').show()">{{ __('Request cancellation') }}</flux:button>
            @endif

            <flux:text class="text-sm">{{ __('Questions about this booking?') }} <a href="{{ route('catechist-office') }}" class="font-medium text-brand-700 underline dark:text-brand-300" wire:navigate>{{ __('Catechist office') }}</a></flux:text>
        </aside>
    </div>

    <flux:modal name="cancelModal" class="modal-md">
        <form wire:submit="requestCancellation" class="space-y-4">
            <flux:heading size="lg">{{ __('Request cancellation') }}</flux:heading>
            <flux:text>{{ __('If the offering has been paid, the catechist office will contact you about rescheduling or a refund. Nothing is refunded automatically.') }}</flux:text>
            <flux:textarea wire:model="cancel_reason" :label="__('Reason')" rows="3" :placeholder="__('Why you are cancelling')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Keep booking') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Request cancellation') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
