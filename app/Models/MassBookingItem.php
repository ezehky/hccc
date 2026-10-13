<?php

namespace App\Models;

use App\Enums\StatusMassBooking;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One booked Mass inside a booking.
 */
#[Unguarded]
class MassBookingItem extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'status' => StatusMassBooking::class,
        ];
    }

    // Relationships

    public function booking(): BelongsTo
    {
        return $this->belongsTo(MassBooking::class, 'mass_booking_id');
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(MassOccurrence::class, 'mass_occurrence_id');
    }
}
