<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\StatusMassBooking;
use App\Enums\TransactionViaEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A batch of Mass intentions submitted together, and the one payment behind
 * them. The booking status here and the payment status on the transaction are
 * never the same field.
 */
#[Unguarded]
class MassBooking extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'pricing' => 'array',
            'amount' => MoneyCast::class,
            'publish_consent' => 'boolean',
            'payment_method' => TransactionViaEnum::class,
            'status' => StatusMassBooking::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->reference;
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    // Relationships

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function intentionType(): BelongsTo
    {
        return $this->belongsTo(IntentionType::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MassBookingItem::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // Scopes

    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
