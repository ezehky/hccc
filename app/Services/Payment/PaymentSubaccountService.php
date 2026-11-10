<?php

namespace App\Services\Payment;

use App\Contracts\SupportsSubaccounts;
use App\Enums\PaymentVendorEnum;
use App\Enums\TransactionGroupEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\PaymentSubaccount;
use App\Models\Society;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Split accounts - where a card payment for one collection is shared with
 * the society, harvest committee, catechist's office or appeal it is for.
 *
 * The vendor holds the subaccount and pays its share out; a PaymentSubaccount
 * row is our copy of what the vendor answered, saved only after the vendor has
 * accepted it, so a code on file is a code the vendor knows.
 *
 * A payment finds its split by the same road a transfer finds its bank
 * account: the holder's split for that purpose, else the holder's general
 * split, else the parish's split for that purpose. None anywhere means the
 * whole payment goes to the parish's main account, as it always has.
 *
 * Once a collection has a split, only vendors holding it are offered. A gift
 * meant for a society is never quietly paid into the parish account because
 * the payer picked a vendor the society is not on.
 */
#[Singleton]
class PaymentSubaccountService
{
    /**
     * The vendor fields an update has to be sent on. Anything else on the
     * row is ours alone.
     */
    protected const VENDOR_FIELDS = [
        'business_name',
        'description',
        'bank_code',
        'account_number',
        'contact_email',
        'contact_phone',
        'platform_percentage',
        'status',
    ];

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHICH SPLIT A PAYMENT TAKES

    /**
     * The active splits for a payment of this kind, for this holder - every
     * vendor's copy at the most specific level that has any. Empty when the
     * collection is not split.
     *
     * @return Collection<int, PaymentSubaccount>
     */
    public function forPayment(TransactionGroupEnum $purpose, ?Model $owner = null): Collection
    {
        $owner = $this->holderFor($owner);

        $levels = $owner
            ? [[$owner, $purpose], [$owner, null], [null, $purpose]]
            : [[null, $purpose]];

        foreach ($levels as [$holder, $forPurpose]) {
            $found = PaymentSubaccount::query()
                ->active()
                ->ownedBy($holder)
                ->when(
                    $forPurpose,
                    fn ($query) => $query->where('purpose', $forPurpose),
                    fn ($query) => $query->whereNull('purpose'),
                )
                ->get();

            if ($found->isNotEmpty()) {
                return $found;
            }
        }

        return collect();
    }

    /**
     * The card vendors a payment of this kind can be offered. Every available
     * one when the collection is not split; only those holding its split when
     * it is.
     *
     * @return array<int, PaymentVendorEnum>
     */
    public function vendorsFor(TransactionGroupEnum $purpose, ?Model $owner = null): array
    {
        $splits = $this->forPayment($purpose, $owner);

        return $splits->isEmpty() ? PaymentVendorEnum::checkoutOptions() : $this->checkoutOptionsFor($splits);
    }

    /**
     * The split a checkout through this vendor takes. Null when the collection
     * is not split; the reason when it is, but not on this vendor.
     */
    public function splitFor(TransactionGroupEnum $purpose, ?Model $owner, PaymentVendorEnum $vendor): PaymentSubaccount|string|null
    {
        $splits = $this->forPayment($purpose, $owner);

        if ($splits->isEmpty()) {
            return null;
        }

        return $splits->first(fn (PaymentSubaccount $split) => $split->vendor === $vendor)
            ?? 'This collection can only be paid by card through '.$splits->map(fn (PaymentSubaccount $split) => $split->vendor->label())->unique()->join(', ', ' or ').'.';
    }

    /**
     * The holder a split is kept against. A harvest activity's collection is
     * its harvest year's; anything that keeps no splits of its own - a
     * project, an appeal - is the parish's, reached by purpose.
     */
    public function holderFor(?Model $target): ?Model
    {
        return match (true) {
            $target instanceof Society, $target instanceof HarvestYear => $target,
            $target instanceof HarvestActivity => $target->harvestYear,
            default => null,
        };
    }

    /**
     * The vendors a screen paying one payee can offer: available right now,
     * able to split, and holding an active subaccount from those given.
     *
     * @param  iterable<int, PaymentSubaccount>  $subaccounts
     * @return array<int, PaymentVendorEnum>
     */
    public function checkoutOptionsFor(iterable $subaccounts): array
    {
        $vendors = collect($subaccounts)
            ->filter(fn (PaymentSubaccount $subaccount) => $subaccount->status->isActive())
            ->map(fn (PaymentSubaccount $subaccount) => $subaccount->vendor)
            ->all();

        return array_values(array_filter(
            PaymentVendorEnum::subaccountOptions(),
            fn (PaymentVendorEnum $vendor) => \in_array($vendor, $vendors, true),
        ));
    }

    /**
     * Why a checkout through this vendor cannot be split with this
     * subaccount, or null when it can.
     */
    public function usableWith(PaymentSubaccount $subaccount, PaymentVendorEnum $vendor): ?string
    {
        if (! $vendor->supportsSubaccounts()) {
            return "{$vendor->label()} cannot split a payment with a subaccount.";
        }

        if ($subaccount->vendor !== $vendor) {
            return "This collection's split account is on {$subaccount->vendor->label()}, so the payment has to go through {$subaccount->vendor->label()}.";
        }

        if (! $subaccount->exists || blank($subaccount->subaccount_code)) {
            return "This split account was never created on {$vendor->label()}.";
        }

        if (! $subaccount->status->isActive()) {
            return 'This split account is switched off.';
        }

        // The vendor settles the share in the subaccount's own currency, and the
        // ledger charges in its default. Splitting across the two would be the
        // vendor's guess at a conversion.
        if (strtoupper((string) $subaccount->currency) !== strtoupper(kDefaultCurrency()['code'])) {
            return "This split account takes {$subaccount->currency}, and payments here are charged in ".strtoupper(kDefaultCurrency()['code']).'.';
        }

        return null;
    }

    /**
     * Whether a checkout was ever split with it. One that was stays on file:
     * the payments it took point at it.
     */
    public function isUsed(PaymentSubaccount $subaccount): bool
    {
        return $subaccount->exists && $subaccount->gateways()->exists();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE FORM

    /**
     * The banks a subaccount on this vendor can be settled to. Kept for a day
     * once the vendor has answered - the list barely moves, and the form asks
     * for it every time the vendor is changed. A failure is never kept.
     *
     * @return string|array<int, array{code: string, name: string}>
     */
    public function banks(PaymentVendorEnum $vendor): string|array
    {
        $driver = $vendor->gateway();

        if (! $driver instanceof SupportsSubaccounts) {
            return "{$vendor->label()} has no subaccounts.";
        }

        if (! $vendor->isConfigured()) {
            return "{$vendor->label()} is not configured.";
        }

        $key = "payments:subaccount-banks:{$vendor->value}:".strtoupper(kDefaultCurrency()['code']);

        if (\is_array($cached = Cache::get($key))) {
            return $cached;
        }

        $banks = $driver->banks();

        if (\is_string($banks)) {
            return $banks;
        }

        $banks = collect($banks)->unique('code')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        Cache::put($key, $banks, now()->addDay());

        return $banks;
    }

    /**
     * The holders a split can be kept against, keyed the way the form posts
     * them: "parish", "society:3", "harvest:2".
     *
     * @return array<string, string>
     */
    public function holderOptions(): array
    {
        return [
            'parish' => __('The parish'),
            ...Society::query()->orderBy('name')->get()->mapWithKeys(fn (Society $society) => ["society:{$society->id}" => $society->name])->all(),
            ...HarvestYear::query()->orderByDesc('year')->get()->mapWithKeys(fn (HarvestYear $year) => ["harvest:{$year->id}" => __('Harvest :year', ['year' => $year->year])])->all(),
        ];
    }

    public function holderFromKey(string $key): ?Model
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, null);

        return match ($type) {
            'society' => Society::query()->find($id),
            'harvest' => HarvestYear::query()->find($id),
            default => null,
        };
    }

    public function holderKey(?Model $owner): string
    {
        return match (true) {
            $owner instanceof Society => "society:{$owner->id}",
            $owner instanceof HarvestYear => "harvest:{$owner->id}",
            default => 'parish',
        };
    }

    public function holderLabel(?Model $owner): string
    {
        return match (true) {
            $owner instanceof Society => $owner->name,
            $owner instanceof HarvestYear => __('Harvest :year', ['year' => $owner->year]),
            default => __('The parish'),
        };
    }

    /**
     * The purposes a split can be set aside for - the same giving
     * classifications a bank account takes, plus pledge redemption.
     *
     * @return array<int, TransactionGroupEnum>
     */
    public function purposes(): array
    {
        return TransactionGroupEnum::parishPurposes();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // ACTIONS

    /**
     * Create the subaccount on its vendor, or send it the changes, and save
     * the row only once the vendor has accepted them.
     *
     * Returns the saved row, or why it was refused. An edit that touches none
     * of the vendor's fields is saved without a call.
     */
    public function save(PaymentSubaccount $subaccount): string|PaymentSubaccount
    {
        $vendor = $subaccount->vendor;
        $driver = $vendor?->gateway();

        if (! $driver instanceof SupportsSubaccounts) {
            return ($vendor?->label() ?? 'That provider').' has no subaccounts.';
        }

        if (! $vendor->isConfigured()) {
            return "{$vendor->label()} is not configured.";
        }

        // The parish's general money is the main account. A split for "the
        // parish, everything" would send every payment somewhere else.
        if ($subaccount->owner_type === null && $subaccount->purpose === null) {
            return 'A split held by the parish has to be for one purpose - the parish’s general giving already goes to the main account.';
        }

        if ($subaccount->status->isActive() && $this->clashes($subaccount)) {
            return "This collection already has an active split account on {$vendor->label()}. Switch that one off first.";
        }

        if (! $subaccount->exists) {
            $subaccount->currency = strtoupper(kDefaultCurrency()['code']);
        }

        if ($subaccount->exists && ! $subaccount->isDirty(self::VENDOR_FIELDS)) {
            $subaccount->save();

            return $subaccount;
        }

        // A different bank account is somebody the vendor has to name again;
        // the old account holder's name would be a wrong answer kept on file.
        if ($subaccount->isDirty(['bank_code', 'account_number'])) {
            $subaccount->account_name = null;
        }

        $result = $subaccount->exists ? $driver->updateSubaccount($subaccount) : $driver->createSubaccount($subaccount);

        if (\is_string($result)) {
            return $result;
        }

        $subaccount->subaccount_code = $result['subaccount_code'];
        $subaccount->vendor_record_id = $result['vendor_record_id'] ?? $subaccount->vendor_record_id;
        $subaccount->account_name = $result['account_name'] ?? $subaccount->account_name;
        $subaccount->bank_name = $result['bank_name'] ?? $this->bankName($vendor, $subaccount->bank_code) ?? $subaccount->bank_name;
        $subaccount->save();

        return $subaccount;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // TOOLS

    /**
     * Another active split for the same holder, purpose and vendor. Two would
     * leave which one a checkout takes to the order rows came back in.
     */
    protected function clashes(PaymentSubaccount $subaccount): bool
    {
        return PaymentSubaccount::query()
            ->active()
            ->forVendor($subaccount->vendor)
            ->where('owner_type', $subaccount->owner_type)
            ->where('owner_id', $subaccount->owner_id)
            ->when(
                $subaccount->purpose,
                fn ($query) => $query->where('purpose', $subaccount->purpose),
                fn ($query) => $query->whereNull('purpose'),
            )
            ->when($subaccount->exists, fn ($query) => $query->whereKeyNot($subaccount->id))
            ->exists();
    }

    /**
     * The bank's name from the vendor's own list, for a vendor that answers a
     * create with the code alone.
     */
    protected function bankName(PaymentVendorEnum $vendor, ?string $code): ?string
    {
        $banks = $this->banks($vendor);

        return \is_array($banks) ? (collect($banks)->firstWhere('code', $code)['name'] ?? null) : null;
    }
}
