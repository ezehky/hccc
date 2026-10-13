<?php

namespace App\Listeners;

use App\Events\PaymentSucceeded;
use App\Models\MassBooking;
use App\Services\MassBookingService;
use App\Services\ReceiptService;

/**
 * What a verified payment means for the parish.
 *
 * Every verified path - a gateway callback or webhook, an approved transfer
 * slip, a verified office entry - dispatches PaymentSucceeded, so this is the
 * one place a receipt is issued and a booking confirmed, whichever way the
 * money arrived. The event is dispatched after commit, so a booking is never
 * confirmed against a payment that then rolled back; should this listener fail,
 * the payment stays verified and the booking waits in the review queue rather
 * than the other way round. Discovered automatically from app/Listeners.
 */
class SettleParishPayment
{
    public function handle(PaymentSucceeded $event): void
    {
        $transaction = $event->transaction;

        if ($transaction->transactionable instanceof MassBooking) {
            app(MassBookingService::class)->paymentVerified($transaction->transactionable);
        }

        // Last, and allowed to fail: a receipt that could not be issued leaves the
        // payment verified with its receipt pending, never the other way round.
        app(ReceiptService::class)->issue($transaction);
    }
}
