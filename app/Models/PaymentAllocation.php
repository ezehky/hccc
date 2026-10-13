<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TransactionGroupEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One share of a payment and what it paid for. Society and zone are kept by
 * name as well as id so history reads the same after a rename.
 */
#[Unguarded]
class PaymentAllocation extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'allocation_group' => TransactionGroupEnum::class,
            'amount' => MoneyCast::class,
        ];
    }

    // Relationships

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function allocatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function harvestYear(): BelongsTo
    {
        return $this->belongsTo(HarvestYear::class);
    }

    public function society(): BelongsTo
    {
        return $this->belongsTo(Society::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }
}
