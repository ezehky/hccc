<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The recurring template a Mass occurrence is generated from.
 */
#[Unguarded]
class MassRule extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'capacity' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function weekdayName(): string
    {
        return kWeekdayName($this->weekday);
    }

    public function label(): string
    {
        return $this->weekdayName().' '.kParishTime($this->start_time).($this->outstation ? ' at '.$this->outstation->name : '');
    }

    // Relationships

    /**
     * Null is the parish church.
     */
    public function outstation(): BelongsTo
    {
        return $this->belongsTo(Outstation::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(MassOccurrence::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    /**
     * One church's rules. Null is the parish church.
     */
    #[Scope]
    protected function atChurch(Builder $query, ?int $outstationId): void
    {
        $query->where('outstation_id', $outstationId);
    }

    #[Scope]
    protected function inWeekOrder(Builder $query): void
    {
        $query->orderBy('weekday')->orderBy('start_time');
    }
}
