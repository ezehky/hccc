<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A candidate for investiture into a knighthood, published like a marriage
 * bann: approved public fields only, shown only inside the publication window.
 */
#[Unguarded]
class KnighthoodBann extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'investiture_on' => 'date',
            'publish_from' => 'date',
            'publish_until' => 'date',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->candidateName();
    }

    /**
     * The account's name where linked, so a correction there reaches the bann.
     */
    public function candidateName(): string
    {
        return (string) ($this->user?->name ?? $this->candidate_name);
    }

    // Relationships

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Society::class, 'society_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // Scopes

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE)
            ->whereDate('publish_from', '<=', today())
            ->whereDate('publish_until', '>=', today());
    }
}
