<?php

namespace App\Models;

use App\Enums\StatusAppointment;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A private office appointment.
 */
#[Unguarded]
class Appointment extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => StatusAppointment::class,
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

    public function service(): BelongsTo
    {
        return $this->belongsTo(OfficeService::class, 'office_service_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
