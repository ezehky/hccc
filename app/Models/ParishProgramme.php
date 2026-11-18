<?php

namespace App\Models;

use App\Enums\ProgrammeGroupEnum;
use App\Enums\ProgrammeRepeatEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One standing item of the parish programme - "Infant Baptism Class, every last
 * Saturday at 10:00 AM, Parish Office Complex". Nothing is generated from it:
 * occursOn() answers for any date, which is all the homepage's "today" box and
 * the public page need.
 */
#[Unguarded]
class ParishProgramme extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'programme_group' => ProgrammeGroupEnum::class,
            'programme_repeat' => ProgrammeRepeatEnum::class,
            'weekdays' => 'array',
            'month_week' => 'integer',
            'month_weekday' => 'integer',
            'flow_order' => 'integer',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    /**
     * Whether it holds on this parish date. "The last Saturday" is the Saturday
     * with no Saturday after it in the same month.
     */
    public function occursOn(CarbonInterface $date): bool
    {
        return match ($this->programme_repeat) {
            ProgrammeRepeatEnum::DAILY => true,
            ProgrammeRepeatEnum::WEEKLY => \in_array($date->dayOfWeek, array_map('intval', (array) $this->weekdays), true),
            ProgrammeRepeatEnum::MONTHLY => $date->dayOfWeek === $this->month_weekday
                && ($this->month_week === -1
                    ? $date->copy()->addWeek()->month !== $date->month
                    : (int) ceil($date->day / 7) === $this->month_week),
        };
    }

    /**
     * "Every day", "Weekdays", "Every Saturday", "Tuesdays & Thursdays",
     * "Every last Saturday of the month".
     */
    public function scheduleLabel(): string
    {
        if ($this->programme_repeat->isDaily()) {
            return __('Every day');
        }

        if ($this->programme_repeat->isMonthly()) {
            $week = ProgrammeRepeatEnum::monthWeeks()[$this->month_week] ?? '';

            return __('Every :week :day of the month', ['week' => strtolower(__($week)), 'day' => __(kWeekdayName((int) $this->month_weekday))]);
        }

        $days = collect((array) $this->weekdays)->map(fn ($day) => (int) $day)->sortBy(fn (int $day) => ($day + 6) % 7)->values();

        return match (true) {
            $days->all() === [1, 2, 3, 4, 5] => __('Weekdays'),
            $days->all() === [6, 0] => __('Weekends'),
            $days->count() === 7 => __('Every day'),
            $days->count() === 1 => __('Every :day', ['day' => __(kWeekdayName($days->first()))]),
            default => $days->map(fn (int $day) => __(kWeekdayName($day)).'s')->join(', ', ' & '),
        };
    }

    /**
     * "10:00 AM", "9:00 AM - 2:00 PM", or the note when there is no clock time:
     * "After the morning Mass".
     */
    public function timeLabel(): ?string
    {
        if (! $this->start_time) {
            return $this->time_note;
        }

        $time = kParishTime($this->start_time).($this->end_time ? ' - '.kParishTime($this->end_time) : '');

        return $this->time_note ? "{$time} ({$this->time_note})" : $time;
    }

    /**
     * The room, and the church when it is an outstation: "Parish Office
     * Complex", "Our Lady of Grace Chapel".
     */
    public function placeLabel(): ?string
    {
        return collect([$this->venue, $this->outstation?->name])->filter()->unique()->join(', ') ?: null;
    }

    // Relationships

    /**
     * Null is the parish church.
     */
    public function outstation(): BelongsTo
    {
        return $this->belongsTo(Outstation::class);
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
        $query->orderBy('flow_order')->orderBy('start_time')->orderBy('id');
    }
}
