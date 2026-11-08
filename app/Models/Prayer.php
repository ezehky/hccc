<?php

namespace App\Models;

use App\Enums\PrayerCategoryEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One prayer, or one part of a devotion, in the parish prayer book.
 */
#[Unguarded]
class Prayer extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'prayer_category' => PrayerCategoryEnum::class,
            'prayer_days' => 'array',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * Whether the prayer belongs to the given weekday, 0 for Sunday. A prayer
     * with no days belongs to none in particular, so it is never "today's".
     */
    public function isForDay(int $weekday): bool
    {
        return \in_array($weekday, array_map('intval', $this->prayer_days ?? []), true);
    }

    /**
     * "Monday & Saturday" - the days in week order, Sunday last as a parish
     * week is read. Null when the prayer is not tied to a day.
     */
    public function daysLabel(): ?string
    {
        if (! $this->prayer_days) {
            return null;
        }

        $days = collect($this->prayer_days)
            ->map(fn ($day) => (int) $day)
            ->sortBy(fn (int $day) => $day === 0 ? 7 : $day)
            ->map(fn (int $day) => kWeekdayName($day))
            ->values();

        return $days->count() > 1
            ? $days->slice(0, -1)->implode(', ').' & '.$days->last()
            : $days->first();
    }

    public function label(): string
    {
        return $this->title;
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('id');
    }
}
