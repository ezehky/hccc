<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A promise to give. How much of it has been kept is PledgeService's to work
 * out from the ledger; nothing here stores it.
 */
#[Unguarded]
class Pledge extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'pledged_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'cancelled_at' => 'datetime',
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->pledgerName().' - '.kMoneyFormat($this->amount, convert: false, decodeHtml: true);
    }

    /**
     * A person's, a society's or a zone's name - whichever pledged.
     */
    public function pledgerName(): string
    {
        return (string) ($this->pledger?->name ?? __('Unknown'));
    }

    /**
     * What the pledge is towards: "harvest 2026", a project's title, "the parish".
     */
    public function targetLabel(): string
    {
        $target = $this->pledgeable;

        return match (true) {
            $target === null => __('the parish'),
            $target instanceof HarvestYear => __('harvest :year', ['year' => $target->year]),
            method_exists($target, 'label') => (string) $target->label(),
            default => class_basename($target),
        };
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    // Relationships

    public function pledger(): MorphTo
    {
        return $this->morphTo();
    }

    public function pledgeable(): MorphTo
    {
        return $this->morphTo();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    // Scopes

    #[Scope]
    protected function standing(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /**
     * Pledges towards one target, or - with null - towards the parish generally.
     */
    #[Scope]
    protected function towards(Builder $query, ?Model $target): void
    {
        $target
            ? $query->where('pledgeable_type', $target->getMorphClass())->where('pledgeable_id', $target->getKey())
            : $query->whereNull('pledgeable_type');
    }
}
