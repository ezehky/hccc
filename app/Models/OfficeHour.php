<?php

namespace App\Models;

use App\Enums\OfficeHourGroupEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weekday's opening window for an office or a service.
 */
#[Unguarded]
class OfficeHour extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'office_hour_group' => OfficeHourGroupEnum::class,
            'weekday' => 'integer',
        ];
    }

    // Relationships

    public function service(): BelongsTo
    {
        return $this->belongsTo(OfficeService::class, 'office_service_id');
    }

    // Scopes

    #[Scope]
    protected function inWeekOrder(Builder $query): void
    {
        $query->orderBy('weekday')->orderBy('opens_at');
    }
}
