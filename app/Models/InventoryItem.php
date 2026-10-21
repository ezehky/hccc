<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\InventoryConditionEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of a holder's inventory. Kept through InventoryService, which says
 * who may change which list.
 */
#[Unguarded]
class InventoryItem extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'unit_value' => MoneyCast::class,
            'item_condition' => InventoryConditionEnum::class,
            'acquired_on' => 'immutable_date',
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->name;
    }

    /**
     * "12 bags", "1" - the quantity as people say it.
     */
    public function quantityLabel(): string
    {
        $quantity = rtrim(rtrim(number_format($this->quantity, 2, '.', ','), '0'), '.');

        return trim($quantity.' '.($this->unit ?? ''));
    }

    public function totalValue(): ?float
    {
        return $this->unit_value === null ? null : $this->unit_value * $this->quantity;
    }

    // Relationships

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    // Scopes

    #[Scope]
    protected function ownedBy(Builder $query, Model $owner): void
    {
        $query->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey());
    }
}
