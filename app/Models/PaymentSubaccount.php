<?php

namespace App\Models;

use App\Enums\PaymentVendorEnum;
use App\Enums\StatusDefault;
use App\Enums\TransactionGroupEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A split account a card payment for one collection is shared with - a
 * vendor's subaccount, settled to a bank account of its own. The parish's main
 * account keeps platform_percentage of each payment; the vendor pays the rest
 * out to the subaccount.
 *
 * Which collection is the holder and purpose, read the way a bank account is:
 * chosen for a payment by PaymentSubaccountService::forPayment(), never picked
 * by the payer. One row is one vendor's copy, so a checkout split with it can
 * only go through that vendor.
 */
#[Unguarded]
class PaymentSubaccount extends Model
{
    use WithDynamicModelFormatting;

    protected $attributes = [
        'platform_percentage' => 0,
        'status' => StatusDefault::ACTIVE->value,
    ];

    protected function casts(): array
    {
        return [
            'vendor' => PaymentVendorEnum::class,
            'purpose' => TransactionGroupEnum::class,
            'platform_percentage' => 'float',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * What the subaccount receives of each payment, as a percentage.
     */
    public function subaccountPercentage(): float
    {
        return round(100 - (float) $this->platform_percentage, 2);
    }

    /**
     * The account number with all but its last four digits hidden, for a
     * listing that has no need to show the whole of it.
     */
    public function maskedAccountNumber(): string
    {
        $number = (string) $this->account_number;

        return \strlen($number) > 4 ? str_repeat('•', 4).substr($number, -4) : $number;
    }

    public function label(): string
    {
        return "{$this->business_name} · {$this->vendor->label()}";
    }

    public function purposeLabel(): string
    {
        return $this->purpose?->label() ?? __('Everything it collects');
    }

    // Relationships

    /**
     * The society or harvest year whose collection this is. Null is the parish.
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function gateways(): HasMany
    {
        return $this->hasMany(TransactionGateway::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function forVendor(Builder $query, PaymentVendorEnum $vendor): void
    {
        $query->where('vendor', $vendor);
    }

    #[Scope]
    protected function ownedBy(Builder $query, ?Model $owner): void
    {
        $owner
            ? $query->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey())
            : $query->whereNull('owner_type');
    }

    #[Scope]
    protected function alphabetical(Builder $query): void
    {
        $query->orderBy('business_name');
    }
}
