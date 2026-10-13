<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\MassPricingEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of Mass intention and the offering rule that prices it.
 */
#[Unguarded]
class IntentionType extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'pricing_mode' => MassPricingEnum::class,
            'amount' => MoneyCast::class,
            'requires_approval' => 'boolean',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->name;
    }

    // Relationships

    public function bookings(): HasMany
    {
        return $this->hasMany(MassBooking::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('id');
    }
}
