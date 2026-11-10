<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\PaymentVendorEnum;
use App\Enums\StatusTransaction;
use App\Enums\StatusTransferReview;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionTypeEnum;
use App\Enums\TransactionViaEnum;
use App\Enums\TransactionWalletEnum;
use App\Events\PaymentSucceeded;
use App\Models\BankAccount;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubaccount;
use App\Models\Society;
use App\Models\Transaction;
use App\Models\TransactionEvidence;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The parish side of the one ledger.
 *
 * Every parish receipt - a Mass offering, a levy, a tithe, a project gift - is a
 * single row in `transactions`, written through TransactionService, with its
 * purposes on `payment_allocations`. This service adds what the kit's ledger
 * does not know about: payments keyed in by staff, transfer slips and their
 * review, how one payment is split, and the totals reports read.
 *
 * Gateway payments do not come through here. They are opened and verified by
 * PaymentService, and meet this service again only through PaymentSucceeded,
 * which every verified path dispatches, so a receipt and a booking update
 * happen the same way whichever route the money took.
 */
#[Singleton]
class ParishPaymentService
{
    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // MANUAL ENTRY

    /**
     * Record money received at the office.
     *
     * Returns the reason it was refused, or the transaction. A reference that is
     * already on file for the same method is refused rather than entered twice -
     * a teller slip handed in at the catechist office and then again at the
     * parish office is one payment.
     *
     * @param  array{name: string, email?: ?string, phone?: ?string}  $payer
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function recordManual(
        array $payer,
        TransactionViaEnum $method,
        float $amount,
        array $allocations,
        User $recorder,
        bool $verify,
        ?string $receivedAt = null,
        ?string $externalReference = null,
        ?User $owner = null,
        ?Model $against = null,
        ?string $description = null,
    ): string|Transaction {
        if (! \in_array($method, TransactionViaEnum::manualMethods(), true)) {
            return 'That payment method cannot be recorded by hand.';
        }

        if (round($amount, 2) <= 0) {
            return 'The amount must be more than zero.';
        }

        if ($reason = $this->allocationProblem($amount, $allocations)) {
            return $reason;
        }

        if ($externalReference && $this->referenceInUse($method, $externalReference)) {
            return "The reference {$externalReference} has already been recorded for a {$method->label(true)} payment.";
        }

        $group = $allocations[0]['group'];

        $transaction = DB::transaction(function () use ($payer, $method, $amount, $allocations, $recorder, $verify, $receivedAt, $externalReference, $owner, $against, $description, $group) {
            $transaction = app(TransactionService::class)->record(
                $owner,
                TransactionTypeEnum::CREDIT,
                $group,
                $amount,
                $description ?: $group->label().' - '.$method->label(),
                $method,
                TransactionWalletEnum::NONE,
                $verify ? StatusTransaction::CONFIRMED : StatusTransaction::QUEUED,
                $against,
                attributes: [
                    'payer_name' => $payer['name'],
                    'payer_email' => $payer['email'] ?? null,
                    'payer_phone' => $payer['phone'] ?? null,
                    'currency' => config('parish.currency', 'NGN'),
                    'received_at' => $receivedAt ? kParishDate($receivedAt) : now(),
                    'recorded_by' => $recorder->id,
                    'verified_by' => $verify ? $recorder->id : null,
                    'verified_at' => $verify ? now() : null,
                    'external_reference' => $externalReference,
                ],
            );

            $this->allocate($transaction, $allocations);

            app(ActivityLogService::class)->logActivity(
                ActivityActionEnum::TRANSACTION_CREATE,
                " manual {$method->label(true)} payment {$transaction->reference} from {$payer['name']}",
                model: $transaction,
            );

            return $transaction;
        });

        if ($verify) {
            PaymentSucceeded::dispatch($transaction);
        }

        return $transaction;
    }

    /**
     * Confirm a manual entry that was keyed in unverified - by a second member of
     * staff where parish policy wants two pairs of eyes on cash.
     */
    public function verifyManual(Transaction $transaction, User $verifier): ?string
    {
        if (! $transaction->isManualEntry() || ! $transaction->status->isQueued()) {
            return 'Only a queued manual entry can be verified here.';
        }

        $transaction->verified_by = $verifier->id;
        $transaction->verified_at = now();

        if ($reason = app(TransactionService::class)->settle($transaction, StatusTransaction::CONFIRMED, 'verified by '.$verifier->name)) {
            return $reason;
        }

        PaymentSucceeded::dispatch($transaction->fresh());

        return null;
    }

    public function referenceInUse(TransactionViaEnum $method, string $reference): bool
    {
        return Transaction::query()
            ->where('via', $method)
            ->where('external_reference', $reference)
            ->whereNotIn('status', [StatusTransaction::FAILED, StatusTransaction::CANCELLED, StatusTransaction::REJECTED])
            ->exists();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // GIVING

    /**
     * A gift or levy from the site, by card or by bank transfer. The Give page
     * and the harvest levy page both come through here, so a tithe and a levy
     * reach the ledger by exactly the same road as a Mass offering.
     *
     * Returns the reason it could not start, or the transaction - a PROCESSING
     * one whose gateway URL the page redirects to, or a QUEUED transfer.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array{amount?: ?float, date?: ?string, reference?: ?string, narration?: ?string}  $claim
     */
    public function give(
        User $user,
        float $amount,
        array $allocations,
        string $method,
        ?UploadedFile $evidence = null,
        array $claim = [],
        ?Model $against = null,
        ?string $description = null,
    ): string|Transaction {
        if ($reason = $this->allocationProblem($amount, $allocations)) {
            return $reason;
        }

        $group = $allocations[0]['group'];
        $description ??= $group->label();

        if ($method === 'transfer') {
            if (! $this->transferAccountFor($group, $allocations)) {
                return 'Bank transfer is not available right now.';
            }

            if (! $evidence) {
                return 'Attach the transfer slip so the parish can verify it.';
            }

            return $this->submitTransfer($user, $amount, $allocations, $evidence, $claim, $against, $description);
        }

        $vendor = PaymentVendorEnum::tryFrom($method);

        if (! $vendor || $vendor->isManual() || ! $vendor->isAvailable()) {
            return 'Card payment is not available right now.';
        }

        // A collection with a split account of its own - a society's, the
        // harvest committee's, the catechist's office's - is shared with it.
        $split = $this->splitFor($group, $allocations, $vendor);

        if (\is_string($split)) {
            return $split;
        }

        $result = app(Payment\PaymentService::class)->checkout(
            $user,
            $vendor,
            $amount,
            $description,
            $group,
            TransactionTypeEnum::CREDIT,
            TransactionWalletEnum::NONE,
            $against,
            subaccount: $split,
        );

        // The allocation is written whether or not the vendor opened a checkout,
        // so a failed attempt still says what it was for when support looks.
        $latest = Transaction::query()->where('user_id', $user->id)->where('via', TransactionViaEnum::PAYMENT_GATEWAY)->latest('id')->first();

        if ($latest && ! $latest->allocations()->exists()) {
            $this->allocate($latest, $allocations);
        }

        return $result;
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // BANK TRANSFERS

    /**
     * A transfer the payer says they made, with the slip that shows it.
     *
     * Written QUEUED: an uploaded picture is not money. Nothing counts towards a
     * receipt, a total or a levy balance until a reviewer has checked the bank
     * statement and approved it.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array{amount?: ?float, date?: ?string, reference?: ?string, narration?: ?string}  $claim
     */
    public function submitTransfer(
        User $user,
        float $amount,
        array $allocations,
        UploadedFile $file,
        array $claim = [],
        ?Model $against = null,
        ?string $description = null,
    ): string|Transaction {
        if ($reason = $this->allocationProblem($amount, $allocations)) {
            return $reason;
        }

        $group = $allocations[0]['group'];

        // The account the payer was shown, worked out the same way the page did,
        // so the slip records what finance should look for on which statement.
        $claim['bank_account_id'] ??= $this->transferAccountFor($group, $allocations)?->id;

        return DB::transaction(function () use ($user, $amount, $allocations, $file, $claim, $against, $description, $group) {
            $transaction = app(TransactionService::class)->record(
                $user,
                TransactionTypeEnum::CREDIT,
                $group,
                $amount,
                $description ?: $group->label().' - bank transfer',
                TransactionViaEnum::BANK_TRANSFER,
                TransactionWalletEnum::NONE,
                StatusTransaction::QUEUED,
                $against,
                attributes: [
                    'currency' => config('parish.currency', 'NGN'),
                    'external_reference' => $claim['reference'] ?? null,
                ],
            );

            $this->allocate($transaction, $allocations);
            $this->attachEvidence($transaction, $file, $claim);

            return $transaction;
        });
    }

    /**
     * Another slip against the same payment, after a rejection. The rejected one
     * stays on file beside it.
     *
     * @param  array{amount?: ?float, date?: ?string, reference?: ?string, narration?: ?string}  $claim
     */
    public function resubmitEvidence(Transaction $transaction, UploadedFile $file, array $claim = []): ?string
    {
        if (! $transaction->status->isQueued() || ! $transaction->via->isBankTransfer()) {
            return 'This payment is no longer waiting for a transfer slip.';
        }

        if ($transaction->evidence()->where('review_status', StatusTransferReview::PENDING)->exists()) {
            return 'A slip for this payment is already waiting for review.';
        }

        $this->attachEvidence($transaction, $file, $claim);

        return null;
    }

    /**
     * Approve or reject one slip. Approval is the moment the money is verified:
     * the payment is confirmed, its verifier recorded, and PaymentSucceeded does
     * the rest. A rejection needs a reason and leaves the payment open for a
     * corrected slip.
     */
    public function reviewTransfer(TransactionEvidence $evidence, bool $approve, User $reviewer, ?string $note = null): ?string
    {
        if (! $approve && blank($note)) {
            return 'Say why the transfer is being rejected - the payer sees the reason.';
        }

        $outcome = DB::transaction(function () use ($evidence, $approve, $reviewer, $note) {
            $locked = TransactionEvidence::query()->whereKey($evidence->id)->lockForUpdate()->firstOrFail();

            if (! $locked->review_status->isPending()) {
                return 'This slip has already been reviewed.';
            }

            $locked->review_status = $approve ? StatusTransferReview::APPROVED : StatusTransferReview::REJECTED;
            $locked->reviewed_by = $reviewer->id;
            $locked->reviewed_at = now();
            $locked->review_note = $note;
            $locked->save();

            if (! $approve) {
                app(ActivityLogService::class)->logActivity(
                    ActivityActionEnum::TRANSACTION_REJECT,
                    " transfer slip for {$locked->transaction->reference} - {$note}",
                    model: $locked->transaction,
                );

                return null;
            }

            $transaction = $locked->transaction;
            $transaction->verified_by = $reviewer->id;
            $transaction->received_at = $locked->transfer_date ?? now();

            return app(TransactionService::class)->settle($transaction, StatusTransaction::CONFIRMED, 'transfer verified by '.$reviewer->name);
        });

        if ($outcome === null && $approve) {
            PaymentSucceeded::dispatch($evidence->transaction->fresh());
        }

        return $outcome;
    }

    /**
     * Stream a slip to somebody allowed to see it: the payer, or staff with
     * finance access. Everyone else gets a 404, which is also what a guessed id
     * gets.
     */
    public function downloadEvidence(TransactionEvidence $evidence, User $viewer): StreamedResponse
    {
        $owns = $evidence->transaction->user_id !== null && $evidence->transaction->user_id === $viewer->id;
        $staff = $viewer->isAdmin() && kGate('finance.transfers', user: $viewer);

        abort_unless($owns || $staff, 404);

        $disk = Storage::disk(config('parish.evidence_disk', 'local'));

        abort_unless($disk->exists($evidence->evidence), 404);

        return $disk->download($evidence->evidence, 'transfer-'.$evidence->transaction->reference.'.'.pathinfo($evidence->evidence, PATHINFO_EXTENSION), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  array{amount?: ?float, date?: ?string, reference?: ?string, narration?: ?string}  $claim
     */
    protected function attachEvidence(Transaction $transaction, UploadedFile $file, array $claim): TransactionEvidence
    {
        // A random name on a private disk. The original filename never reaches
        // storage, and nothing on this disk has a public URL.
        $path = $file->store('evidence/'.now()->format('Y/m'), config('parish.evidence_disk', 'local'));

        return $transaction->evidence()->create([
            'evidence' => $path,
            'narration' => $claim['narration'] ?? null,
            'claimed_amount' => $claim['amount'] ?? $transaction->amount,
            'transfer_date' => $claim['date'] ?? null,
            'bank_reference' => $claim['reference'] ?? null,
            'bank_account_id' => $claim['bank_account_id'] ?? null,
            'review_status' => StatusTransferReview::PENDING,
        ]);
    }

    /**
     * The account a transfer for this purpose is paid into. The holder is the
     * first allocation's subject when it keeps accounts of its own - a harvest
     * year, a society - and otherwise the parish.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function transferAccountFor(TransactionGroupEnum $group, array $allocations = []): ?BankAccount
    {
        $holder = $allocations[0]['allocatable'] ?? null;
        $holder = $holder instanceof Model && method_exists($holder, 'bankAccounts') ? $holder : null;

        return app(BankAccountService::class)->forPayment($group, $holder);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // SPLIT ACCOUNTS

    /**
     * The card vendors a payment for this purpose can be offered. Where the
     * collection is split, only the vendors holding its split account - every
     * payment page asks here rather than for every vendor there is.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     * @return array<int, PaymentVendorEnum>
     */
    public function vendorsFor(TransactionGroupEnum $group, array $allocations = []): array
    {
        return app(Payment\PaymentSubaccountService::class)->vendorsFor($group, $allocations[0]['allocatable'] ?? null);
    }

    /**
     * The split account a card payment through this vendor is shared with.
     * Null when the collection has none; the reason when it has one, but not
     * on this vendor.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function splitFor(TransactionGroupEnum $group, array $allocations, PaymentVendorEnum $vendor): PaymentSubaccount|string|null
    {
        return app(Payment\PaymentSubaccountService::class)->splitFor($group, $allocations[0]['allocatable'] ?? null, $vendor);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // ALLOCATIONS

    /**
     * Why a split cannot be written, or null when it can. Checked before any row
     * is written, so a bad split never leaves a payment half-allocated.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function allocationProblem(float $amount, array $allocations): ?string
    {
        if ($allocations === []) {
            return 'Say what the payment is for.';
        }

        $total = 0;

        foreach ($allocations as $allocation) {
            if (! ($allocation['group'] ?? null) instanceof TransactionGroupEnum) {
                return 'Every share of a payment needs a purpose.';
            }

            $share = (int) round(((float) ($allocation['amount'] ?? 0)) * 100);

            if ($share <= 0) {
                return 'Every share of a payment must be more than zero.';
            }

            $total += $share;
        }

        // Compared in minor units. Floats that "look" equal are not a check.
        if ($total !== (int) round($amount * 100)) {
            return 'The shares add up to '.kMoney($total / 100).', not the '.kMoney($amount).' received.';
        }

        return null;
    }

    /**
     * Write a payment's shares, with society and zone names frozen beside their ids.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function allocate(Transaction $transaction, array $allocations): void
    {
        foreach ($allocations as $allocation) {
            $society = filled($allocation['society_id'] ?? null) ? Society::query()->find($allocation['society_id']) : null;
            $zone = filled($allocation['zone_id'] ?? null) ? Zone::query()->find($allocation['zone_id']) : null;
            $target = $allocation['allocatable'] ?? null;

            $transaction->allocations()->create([
                'allocation_group' => $allocation['group'],
                'allocatable_type' => $target?->getMorphClass(),
                'allocatable_id' => $target?->getKey(),
                'amount' => (float) $allocation['amount'],
                'harvest_year_id' => $allocation['harvest_year_id'] ?? null,
                'society_id' => $society?->id,
                'society_name' => $society?->name,
                'zone_id' => $zone?->id,
                'zone_name' => $zone?->name,
                'pledge_id' => $allocation['pledge_id'] ?? null,
                'note' => filled($allocation['note'] ?? null) ? mb_substr((string) $allocation['note'], 0, 190) : null,
            ]);
        }
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // REPORTS

    /**
     * Verified receipts by purpose between two received dates, summed over
     * allocations so a split payment is counted once per share and never once
     * per payment. Refunds and net are kept apart, and every figure is per
     * currency - naira and dollars are never added together.
     *
     * @return array<string, array{purposes: array<string, float>, gross: float, refunds: float, net: float, payments: int}>
     */
    public function totals(?string $from = null, ?string $until = null): array
    {
        $verified = fn ($query) => $query
            ->where('transactions.status', StatusTransaction::CONFIRMED)
            ->when($from, fn ($inner) => $inner->whereDate('transactions.received_at', '>=', $from))
            ->when($until, fn ($inner) => $inner->whereDate('transactions.received_at', '<=', $until));

        $rows = PaymentAllocation::query()
            ->join('transactions', 'transactions.id', '=', 'payment_allocations.transaction_id')
            ->tap($verified)
            ->groupBy('transactions.currency', 'payment_allocations.allocation_group')
            ->selectRaw('transactions.currency as currency, payment_allocations.allocation_group as purpose, sum(payment_allocations.amount) as minor, count(distinct transactions.id) as payments')
            ->get();

        $refunds = Transaction::query()
            ->where('transaction_group', TransactionGroupEnum::REFUND)
            ->where('status', StatusTransaction::CONFIRMED)
            ->when($from, fn ($inner) => $inner->whereDate('created_at', '>=', $from))
            ->when($until, fn ($inner) => $inner->whereDate('created_at', '<=', $until))
            ->groupBy('currency')
            ->selectRaw('currency, sum(amount) as minor')
            ->pluck('minor', 'currency');

        $payments = Transaction::query()
            ->tap($verified)
            ->whereHas('allocations')
            ->groupBy('currency')
            ->selectRaw('currency, count(*) as total')
            ->pluck('total', 'currency');

        $report = [];

        foreach ($rows as $row) {
            $currency = $row->currency ?: config('parish.currency', 'NGN');
            $report[$currency] ??= ['purposes' => [], 'gross' => 0.0, 'refunds' => 0.0, 'net' => 0.0, 'payments' => (int) ($payments[$currency] ?? 0)];
            $report[$currency]['purposes'][$row->purpose] = (int) $row->minor / 100;
            $report[$currency]['gross'] += (int) $row->minor / 100;
        }

        foreach ($report as $currency => $figures) {
            $report[$currency]['refunds'] = (int) ($refunds[$currency] ?? 0) / 100;
            $report[$currency]['net'] = $figures['gross'] - $report[$currency]['refunds'];
        }

        return $report;
    }

    /**
     * Verified money allocated to one target - a project, a harvest year. Pending,
     * rejected and failed payments never inflate a progress figure.
     */
    public function verifiedTotalFor(Model $target, ?TransactionGroupEnum $group = null): float
    {
        return (int) PaymentAllocation::query()
            ->where('allocatable_type', $target->getMorphClass())
            ->where('allocatable_id', $target->getKey())
            ->when($group, fn ($query) => $query->where('allocation_group', $group))
            ->whereHas('transaction', fn ($query) => $query->where('status', StatusTransaction::CONFIRMED))
            ->sum('amount') / 100;
    }
}
