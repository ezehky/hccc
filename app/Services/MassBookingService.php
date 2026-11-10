<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\MassPricingEnum;
use App\Enums\PaymentVendorEnum;
use App\Enums\StatusMassBooking;
use App\Enums\StatusTransaction;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionTypeEnum;
use App\Enums\TransactionViaEnum;
use App\Enums\TransactionWalletEnum;
use App\Models\BankAccount;
use App\Models\IntentionType;
use App\Models\MassBooking;
use App\Models\MassOccurrence;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mass intentions: pricing, submission, staff entry, and what happens to a
 * booking when its payment is verified.
 *
 * Two statuses are always in play and never merged. The booking's own status
 * says whether the intention will be offered; the transaction's status says
 * whether the money is real. Only verified money, on a Mass that is still
 * going ahead, moves a booking to confirmed.
 */
#[Singleton]
class MassBookingService
{
    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // PRICING

    /**
     * The offering for a selection, from the server-side rule - never from a
     * number the browser sent. Returns the reason when the selection cannot be
     * priced, otherwise the snapshot frozen onto the booking.
     *
     * @return string|array{mode: string, rate: float, count: int, amount: float, currency: string}
     */
    public function quote(IntentionType $type, int $count, ?float $voluntary = null): string|array
    {
        if ($count < 1) {
            return 'Choose at least one Mass.';
        }

        $rate = (float) $type->amount;

        $amount = match ($type->pricing_mode) {
            MassPricingEnum::PER_MASS => round($rate * $count, 2),
            MassPricingEnum::FIXED => $rate,
            MassPricingEnum::VOLUNTARY => round((float) $voluntary, 2),
            MassPricingEnum::FREE => 0.0,
        };

        if ($type->pricing_mode->isVoluntary() && $amount < $rate) {
            return $rate > 0
                ? 'The offering for this intention is at least '.kMoney($rate).'.'
                : 'Enter the offering you wish to make.';
        }

        if ($type->pricing_mode->takesPayment() && $amount <= 0) {
            return 'The offering for this intention has not been set up yet. Please contact the catechist office.';
        }

        return [
            'mode' => $type->pricing_mode->value,
            'rate' => $rate,
            'count' => $count,
            'amount' => $amount,
            'currency' => $type->currency ?: config('parish.currency', 'NGN'),
        ];
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // SUBMISSION

    /**
     * Book the chosen Masses for one intention.
     *
     * All or nothing: the occurrences are locked, re-checked against the cutoff
     * and capacity, and if any one has become unavailable since the preview the
     * whole submission is refused with the reason - the person reviews the
     * revised list rather than being charged for a different one.
     *
     * $method is a gateway vendor value for a card payment, "transfer" for a
     * bank transfer with a slip, or null for an intention that takes no
     * offering. Cash is never a choice here; it is entered by staff.
     *
     * @param  array<int, int>  $occurrenceIds
     * @param  array{amount?: ?float, date?: ?string, reference?: ?string, narration?: ?string}  $claim
     * @return string|array{booking: MassBooking, redirect: ?string}
     */
    public function submit(
        User $user,
        IntentionType $type,
        array $occurrenceIds,
        string $intention,
        ?string $privateNote,
        bool $publishConsent,
        ?string $method,
        ?float $voluntary = null,
        ?UploadedFile $evidence = null,
        array $claim = [],
    ): string|array {
        if (! $type->status->isActive()) {
            return 'That intention type is not available.';
        }

        $occurrenceIds = array_values(array_unique(array_map('intval', $occurrenceIds)));

        if (\count($occurrenceIds) > (int) config('parish.mass.max_occurrences_per_booking', 60)) {
            return 'That is more Masses than one booking can hold. Please split it into smaller bookings.';
        }

        $quote = $this->quote($type, \count($occurrenceIds), $voluntary);

        if (\is_string($quote)) {
            return $quote;
        }

        $takesPayment = $quote['amount'] > 0;

        if ($takesPayment && ! $method) {
            return 'Choose how you will pay the offering.';
        }

        $vendor = null;

        if ($takesPayment && $method !== 'transfer') {
            $vendor = PaymentVendorEnum::tryFrom((string) $method);

            if (! $vendor || $vendor->isManual() || ! $vendor->isAvailable()) {
                return 'Card payment is not available right now. Please choose a bank transfer or pay at the catechist office.';
            }
        }

        if ($takesPayment && $method === 'transfer') {
            if (! $this->transfersEnabled()) {
                return 'Bank transfer is not available right now.';
            }

            if (! $evidence) {
                return 'Attach the transfer slip so the catechist office can verify it.';
            }
        }

        $result = DB::transaction(function () use ($user, $type, $occurrenceIds, $intention, $privateNote, $publishConsent, $quote, $takesPayment, $method, $evidence, $claim) {
            $occurrences = $this->lockAvailable($occurrenceIds);

            if (\is_string($occurrences)) {
                return $occurrences;
            }

            $booking = $this->createBooking(
                [
                    'user_id' => $user->id,
                    'payer_name' => $user->name,
                    'payer_email' => $user->email,
                    'payer_phone' => $user->phone_number ?? null,
                ],
                $type, $occurrences, $intention, $privateNote, $publishConsent, $quote,
                $takesPayment ? ($method === 'transfer' ? TransactionViaEnum::BANK_TRANSFER : TransactionViaEnum::PAYMENT_GATEWAY) : null,
            );

            if (! $takesPayment) {
                $this->setStatus($booking, $type->requires_approval ? StatusMassBooking::AWAITING_REVIEW : StatusMassBooking::CONFIRMED);

                return $booking;
            }

            if ($method === 'transfer') {
                $transaction = app(ParishPaymentService::class)->submitTransfer(
                    $user,
                    $quote['amount'],
                    [$this->allocationFor($booking)],
                    $evidence,
                    $claim,
                    $booking,
                    "Mass offering {$booking->reference}",
                );

                if (\is_string($transaction)) {
                    throw new \RuntimeException($transaction);
                }

                $booking->transaction_id = $transaction->id;
                $booking->save();
                $this->setStatus($booking, StatusMassBooking::AWAITING_REVIEW);
            }

            return $booking;
        });

        if (\is_string($result)) {
            return $result;
        }

        // The checkout is opened after the booking has committed, so a slow or
        // refusing vendor never holds the occurrence locks.
        $redirect = null;

        if ($vendor) {
            $opened = $this->openCheckout($result, $vendor);

            if ($opened instanceof Transaction) {
                $redirect = $opened->gateway->gateway_url;
            }
        }

        return ['booking' => $result->fresh(['items.occurrence', 'transaction']), 'redirect' => $redirect];
    }

    /**
     * Open (or reopen, after a failed attempt) the card checkout for a booking.
     * A retry replaces a failed or abandoned attempt; it never sits beside a
     * payment that is still live or already verified.
     */
    public function openCheckout(MassBooking $booking, PaymentVendorEnum $vendor): string|Transaction
    {
        $current = $booking->transaction;

        if ($current && ($current->status->isConfirmed() || $current->status->isProcessing() || $current->status->isQueued())) {
            return $current->status->isProcessing() && $current->gateway?->gateway_url
                ? $current
                : 'This booking already has a payment in progress.';
        }

        if (! $booking->status->isAwaitingPayment()) {
            return 'This booking is not waiting for a payment.';
        }

        // The catechist's office may keep a split account for Mass offerings.
        $split = app(ParishPaymentService::class)->splitFor(TransactionGroupEnum::MASS_OFFERING, [$this->allocationFor($booking)], $vendor);

        if (\is_string($split)) {
            return $split;
        }

        $transaction = app(PaymentService::class)->checkout(
            $booking->user,
            $vendor,
            (float) $booking->amount,
            "Mass offering {$booking->reference}",
            TransactionGroupEnum::MASS_OFFERING,
            TransactionTypeEnum::CREDIT,
            TransactionWalletEnum::NONE,
            $booking,
            subaccount: $split,
        );

        // A failed attempt is still the booking's latest payment, so the booking
        // page can say "Payment failed - try again" with the vendor's reason.
        $latest = Transaction::query()
            ->where('transactionable_type', $booking->getMorphClass())
            ->where('transactionable_id', $booking->id)
            ->latest('id')
            ->first();

        if ($latest && ! $latest->allocations()->exists()) {
            app(ParishPaymentService::class)->allocate($latest, [$this->allocationFor($booking)]);
        }

        if ($latest) {
            $booking->transaction_id = $latest->id;
            $booking->save();
        }

        return $transaction;
    }

    /**
     * A booking keyed in at the catechist office for somebody who paid there.
     * The only route by which cash reaches a Mass booking: a member of the
     * public cannot claim to have paid at the office by clicking anything.
     *
     * @param  array{name: string, email?: ?string, phone?: ?string}  $payer
     * @param  array<int, int>  $occurrenceIds
     */
    public function staffEntry(
        User $staff,
        array $payer,
        IntentionType $type,
        array $occurrenceIds,
        string $intention,
        ?string $privateNote,
        TransactionViaEnum $method,
        float $received,
        bool $verify,
        ?string $receivedAt = null,
        ?string $reference = null,
        ?User $owner = null,
    ): string|MassBooking {
        $occurrenceIds = array_values(array_unique(array_map('intval', $occurrenceIds)));

        $quote = $this->quote($type, \count($occurrenceIds), $type->pricing_mode->isVoluntary() ? $received : null);

        if (\is_string($quote)) {
            return $quote;
        }

        if ($quote['amount'] > 0 && round($received, 2) !== round($quote['amount'], 2)) {
            return 'The amount received ('.kMoney($received).') does not match the offering for this selection ('.kMoney($quote['amount']).'). Record the correct amount, or reconcile the difference with finance.';
        }

        if ($reference && app(ParishPaymentService::class)->referenceInUse($method, $reference)) {
            return "The reference {$reference} has already been recorded for a {$method->label(true)} payment.";
        }

        $result = DB::transaction(function () use ($staff, $payer, $type, $occurrenceIds, $intention, $privateNote, $method, $verify, $receivedAt, $reference, $owner, $quote) {
            $occurrences = $this->lockAvailable($occurrenceIds);

            if (\is_string($occurrences)) {
                return $occurrences;
            }

            $booking = $this->createBooking(
                [
                    'user_id' => $owner?->id,
                    'payer_name' => $payer['name'],
                    'payer_email' => $payer['email'] ?? null,
                    'payer_phone' => $payer['phone'] ?? null,
                    'entered_by' => $staff->id,
                ],
                $type, $occurrences, $intention, $privateNote, false, $quote,
                $quote['amount'] > 0 ? $method : null,
            );

            if ($quote['amount'] <= 0) {
                $this->setStatus($booking, StatusMassBooking::CONFIRMED);

                return $booking;
            }

            $transaction = app(ParishPaymentService::class)->recordManual(
                $payer,
                $method,
                $quote['amount'],
                [$this->allocationFor($booking)],
                $staff,
                $verify,
                $receivedAt,
                $reference,
                $owner,
                $booking,
                "Mass offering {$booking->reference}",
            );

            if (\is_string($transaction)) {
                throw new \RuntimeException($transaction);
            }

            $booking->transaction_id = $transaction->id;
            $booking->save();

            // A verified entry confirms the booking through PaymentSucceeded once
            // this commits. An unverified one waits for a second pair of eyes.
            if (! $verify) {
                $this->setStatus($booking, StatusMassBooking::AWAITING_REVIEW);
            }

            return $booking;
        });

        // Read back after the commit, by which point PaymentSucceeded has run.
        return \is_string($result) ? $result : $result->fresh();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // AFTER PAYMENT

    /**
     * The payment behind a booking has been verified. Confirm the booking -
     * unless the intention type needs the catechist's approval, or one of its
     * Masses was cancelled while the payment was in flight, in which case the
     * booking waits for a person. Money is never refused or moved here.
     */
    public function paymentVerified(MassBooking $booking): void
    {
        if (! \in_array($booking->status, [StatusMassBooking::AWAITING_PAYMENT, StatusMassBooking::AWAITING_REVIEW], true)) {
            return;
        }

        $booking->loadMissing('items.occurrence', 'intentionType');

        $cancelled = $booking->items->filter(fn ($item) => $item->occurrence->status->isCancelled());

        if ($cancelled->isNotEmpty()) {
            $booking->review_note = 'Paid after '.$cancelled->count().' of its Masses was cancelled. Contact the offerer to reschedule or refund.';
            $booking->save();
            $this->setStatus($booking, StatusMassBooking::AWAITING_REVIEW);

            return;
        }

        $this->setStatus($booking, $booking->intentionType->requires_approval && ! $booking->reviewed_by
            ? StatusMassBooking::AWAITING_REVIEW
            : StatusMassBooking::CONFIRMED);
    }

    /**
     * A catechist approving an intention that needs approval. The money still
     * has to be verified first; approval does not stand in for payment.
     */
    public function approve(MassBooking $booking, User $staff): ?string
    {
        if (! $booking->status->isAwaitingReview()) {
            return 'This booking is not waiting for approval.';
        }

        $paid = $booking->amount <= 0 || $booking->transaction?->status->isConfirmed();

        if (! $paid) {
            return 'The payment for this booking has not been verified yet. Verify the transfer first.';
        }

        $booking->reviewed_by = $staff->id;
        $booking->review_note = null;
        $booking->save();

        $this->setStatus($booking, StatusMassBooking::CONFIRMED);

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::APPROVED, " Mass booking {$booking->reference}", model: $booking);

        return null;
    }

    /**
     * Cancel a booking. Its places are released; its payment is not touched -
     * a refund, where one is due, is a separate, recorded decision.
     */
    public function cancel(MassBooking $booking, string $reason, ?User $staff = null): void
    {
        $booking->review_note = $reason;
        $booking->reviewed_by = $staff?->id ?? $booking->reviewed_by;
        $booking->save();

        $this->setStatus($booking, StatusMassBooking::CANCELLED);

        if ($staff) {
            app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " Mass booking {$booking->reference}: cancelled - {$reason}", model: $booking);
        }
    }

    public function requestCancellation(MassBooking $booking, string $reason): ?string
    {
        if (! \in_array($booking->status, [StatusMassBooking::CONFIRMED, StatusMassBooking::AWAITING_REVIEW, StatusMassBooking::AWAITING_PAYMENT], true)) {
            return 'This booking can no longer be cancelled online.';
        }

        // Nothing paid yet: there is nobody to ask, so it simply ends.
        if (! $booking->transaction || ! $booking->transaction->status->isConfirmed() && ! $booking->transaction->status->isQueued()) {
            $this->cancel($booking, $reason);

            return null;
        }

        $booking->review_note = $reason;
        $booking->save();
        $this->setStatus($booking, StatusMassBooking::CANCELLATION_REQUESTED);

        return null;
    }

    /**
     * Release the places held by card bookings whose checkout failed or was
     * abandoned long ago. A payment that turns up later still lands - it is real
     * money - and goes to review rather than silently overbooking.
     */
    public function releaseStale(int $hours = 24): int
    {
        $released = 0;

        MassBooking::query()
            ->where('status', StatusMassBooking::AWAITING_PAYMENT)
            ->where('created_at', '<=', now()->subHours($hours))
            ->with('transaction')
            ->each(function (MassBooking $booking) use (&$released) {
                $transaction = $booking->transaction;

                if ($transaction && ($transaction->status->isProcessing() || $transaction->status->isConfirmed() || $transaction->status->isQueued())) {
                    return;
                }

                $this->cancel($booking, 'The payment was not completed, so the Masses were released.');
                $released++;
            });

        return $released;
    }

    public function linkToUser(MassBooking $booking, User $user): void
    {
        $booking->user_id = $user->id;
        $booking->save();

        if ($booking->transaction && ! $booking->transaction->user_id) {
            $booking->transaction->user_id = $user->id;
            $booking->transaction->save();
        }

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " Mass booking {$booking->reference}: linked to {$user->email}", model: $booking);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // READING

    /**
     * The intentions for one parish date, grouped by the effective Mass time,
     * for the catechist's Today view. Cancelled bookings are left out; pending
     * ones are included and labelled, because the catechist needs to see them.
     *
     * @return Collection<int, MassOccurrence>
     */
    public function intentionsFor(string $date): Collection
    {
        return MassOccurrence::query()
            ->onDate($date)
            ->chronological()
            ->with(['items' => fn ($items) => $items
                ->whereIn('status', StatusMassBooking::active())
                ->with('booking.intentionType', 'booking.transaction')])
            ->get();
    }

    /**
     * The account a Mass offering is transferred into: the parish's account set
     * aside for offerings, else its general one. Kept by the catechist's office.
     */
    public function transferAccount(): ?BankAccount
    {
        return app(BankAccountService::class)->forPayment(TransactionGroupEnum::MASS_OFFERING);
    }

    public function transfersEnabled(): bool
    {
        return $this->transferAccount() !== null;
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // TOOLS

    /**
     * Lock the chosen occurrences and check every one is still bookable.
     *
     * @param  array<int, int>  $ids
     * @return string|Collection<int, MassOccurrence>
     */
    protected function lockAvailable(array $ids): string|Collection
    {
        if ($ids === []) {
            return 'Choose at least one Mass.';
        }

        $occurrences = MassOccurrence::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

        if ($occurrences->count() !== \count($ids)) {
            return 'One of the chosen Masses no longer exists. Please review your selection.';
        }

        $schedule = app(MassScheduleService::class);
        $problems = [];

        foreach ($occurrences as $occurrence) {
            if ($reason = $schedule->unavailableReason($occurrence)) {
                $problems[] = $occurrence->label().': '.$reason;
            }
        }

        if ($problems) {
            return 'Some of the chosen Masses can no longer be booked, so nothing was booked. '.implode(' ', $problems);
        }

        return $occurrences->sortBy('starts_at')->values();
    }

    /**
     * @param  array<string, mixed>  $owner
     * @param  Collection<int, MassOccurrence>  $occurrences
     * @param  array<string, mixed>  $quote
     */
    protected function createBooking(
        array $owner,
        IntentionType $type,
        Collection $occurrences,
        string $intention,
        ?string $privateNote,
        bool $publishConsent,
        array $quote,
        ?TransactionViaEnum $method,
    ): MassBooking {
        $booking = MassBooking::query()->create([
            ...$owner,
            'reference' => kReferenceId('MB-'),
            'intention_type_id' => $type->id,
            'intention' => trim($intention),
            'private_note' => $privateNote ? trim($privateNote) : null,
            'publish_consent' => $publishConsent,
            'pricing' => $quote,
            'amount' => $quote['amount'],
            'currency' => $quote['currency'],
            'payment_method' => $method,
            'status' => StatusMassBooking::AWAITING_PAYMENT,
        ]);

        foreach ($occurrences as $occurrence) {
            $booking->items()->create([
                'mass_occurrence_id' => $occurrence->id,
                'status' => StatusMassBooking::AWAITING_PAYMENT,
            ]);
        }

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    protected function allocationFor(MassBooking $booking): array
    {
        return [
            'group' => TransactionGroupEnum::MASS_OFFERING,
            'amount' => (float) $booking->amount,
            'allocatable' => $booking,
        ];
    }

    protected function setStatus(MassBooking $booking, StatusMassBooking $status): void
    {
        $booking->status = $status;
        $booking->save();

        $booking->items()->update(['status' => $status]);
    }

    /**
     * Whether a transaction is still the live payment for a booking.
     */
    public function isLivePayment(?Transaction $transaction): bool
    {
        return $transaction !== null && \in_array($transaction->status, [
            StatusTransaction::CONFIRMED, StatusTransaction::PROCESSING, StatusTransaction::QUEUED,
        ], true);
    }
}
