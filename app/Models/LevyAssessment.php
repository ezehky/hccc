<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * What a society or zone has been assessed for one harvest. Balances are
 * derived from verified allocations against it, never stored.
 */
#[Unguarded]
class LevyAssessment extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'due_on' => 'date',
        ];
    }

    // Relationships

    public function harvestYear(): BelongsTo
    {
        return $this->belongsTo(HarvestYear::class);
    }

    public function assessable(): MorphTo
    {
        return $this->morphTo();
    }
}
