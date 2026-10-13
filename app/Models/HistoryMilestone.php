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
 * A moment in the parish history, dated only as precisely as it is known.
 */
#[Unguarded]
class HistoryMilestone extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'day' => 'integer',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * "1998", "March 1998" or "12 March 1998" - never more precise than the
     * record, and never padded with an invented day.
     */
    public function dateLabel(): string
    {
        if (! $this->month) {
            return (string) $this->year;
        }

        $month = date('F', mktime(0, 0, 0, $this->month, 1));

        return trim(($this->day ? $this->day.' ' : '').$month.' '.$this->year);
    }

    public function label(): string
    {
        return $this->title;
    }

    // Relationships

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(ImageFolder::class, 'image_folder_id');
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function chronological(Builder $query): void
    {
        $query->orderBy('year')->orderBy('month')->orderBy('day')->orderBy('flow_order');
    }
}
