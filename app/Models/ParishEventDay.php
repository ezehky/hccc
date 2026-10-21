<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day of an event that keeps other hours than the rest, or is skipped.
 */
#[Unguarded]
class ParishEventDay extends Model
{
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'is_skipped' => 'boolean',
        ];
    }

    // Relationships

    public function event(): BelongsTo
    {
        return $this->belongsTo(ParishEvent::class, 'parish_event_id');
    }
}
