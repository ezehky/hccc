<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Models\Receipt;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Paid receipts.
 *
 * A receipt is issued once, for verified money only, and frozen: the snapshot
 * is what was true at issue, and a later refund adds a note beside it rather
 * than rewriting it. A pending transfer gets an acknowledgement on screen,
 * never one of these.
 */
#[Singleton]
class ReceiptService
{
    /**
     * Issue the receipt for a verified payment, or return the one already
     * issued. Safe to call any number of times, from a listener, a retry or a
     * button: the transaction id is unique on the table, so a race ends with
     * one receipt and the loser reading it back.
     *
     * Null when the payment is not verified - or when issuing failed, which is
     * logged and left for a retry rather than allowed to fail the payment.
     */
    public function issue(Transaction $transaction, ?User $issuer = null): ?Receipt
    {
        if (! $transaction->status->isConfirmed()) {
            return null;
        }

        if ($existing = Receipt::query()->where('transaction_id', $transaction->id)->first()) {
            return $existing;
        }

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($transaction, $issuer) {
                    $receipt = Receipt::query()->create([
                        'number' => $this->nextNumber(),
                        'transaction_id' => $transaction->id,
                        'issued_at' => now(),
                        'issued_by' => $issuer?->id,
                        'snapshot' => $this->snapshot($transaction),
                    ]);

                    if ($issuer) {
                        app(ActivityLogService::class)->logActivity(
                            ActivityActionEnum::RECEIPT_ISSUE,
                            "{$receipt->number} for {$transaction->reference}",
                            model: $transaction,
                        );
                    }

                    return $receipt;
                });
            } catch (QueryException $exception) {
                // Either another request issued this payment's receipt first, or
                // two receipts drew the same number. The first is an answer; the
                // second is worth one more try with a fresh number.
                if ($existing = Receipt::query()->where('transaction_id', $transaction->id)->first()) {
                    return $existing;
                }

                if ($attempt === 3) {
                    Log::error("Receipt for {$transaction->reference} could not be issued: {$exception->getMessage()}");
                }
            }
        }

        return null;
    }

    /**
     * HCC-2026-000042. Sequential within the year, so the office can see a gap.
     */
    protected function nextNumber(): string
    {
        $prefix = config('parish.receipt_prefix', 'HCC').'-'.kParishNow()->year.'-';

        $last = Receipt::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $sequence = $last ? ((int) substr($last, \strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * What the receipt says, written down once. No evidence path, no bank
     * account, no private intention note, no card number - only what a receipt
     * needs to prove a payment.
     *
     * @return array<string, mixed>
     */
    protected function snapshot(Transaction $transaction): array
    {
        $transaction->loadMissing('allocations', 'verifiedBy');

        return [
            'parish' => kParish('name', $this->configuredName()),
            'address' => kParish('address'),
            'reference' => $transaction->reference,
            'payer' => $transaction->payerName(),
            'amount' => (float) $transaction->amount,
            'currency' => $transaction->currency,
            'method' => $transaction->via->label(),
            'received_at' => $transaction->received_at?->toIso8601String(),
            'verified_by' => $transaction->verifiedBy?->name,
            'items' => $transaction->allocations->map(fn ($allocation) => [
                'purpose' => $allocation->allocation_group->label(),
                'detail' => collect([$allocation->note, $allocation->society_name, $allocation->zone_name])->filter()->implode(' / ') ?: null,
                'amount' => (float) $allocation->amount,
            ])->all() ?: [[
                'purpose' => $transaction->transaction_group->label(),
                'detail' => null,
                'amount' => (float) $transaction->amount,
            ]],
        ];
    }

    protected function configuredName(): string
    {
        return (string) (kSiteConfig('name') ?: config('app.name'));
    }
}
