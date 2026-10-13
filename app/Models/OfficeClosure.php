<?php

namespace App\Models;

use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A date an office or a single service is closed.
 */
#[Unguarded]
class OfficeClosure extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'closed_on' => 'date',
        ];
    }

    // Relationships

    public function service(): BelongsTo
    {
        return $this->belongsTo(OfficeService::class, 'office_service_id');
    }
}
