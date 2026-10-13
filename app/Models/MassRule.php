<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
        return $this->weekdayName().' '.kParishTime($this->start_time);
    }

    // Relationships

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

    #[Scope]
    protected function inWeekOrder(Builder $query): void
    {
        $query->orderBy('weekday')->orderBy('start_time');
    }
}
