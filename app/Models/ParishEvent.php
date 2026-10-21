<?php

namespace App\Models;

use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A parish event or activity on the public calendar.
 *
 * An event runs from starts_on to ends_on at start_time-end_time each day,
 * unless a row in parish_event_days says that day keeps other hours or is
 * skipped. schedule() is the one place that works the days out; every page
 * that shows "when" reads it rather than starts_at.
 */
#[Unguarded]
class ParishEvent extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'event_status' => StatusActivity::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    /**
     * Every day the event runs, in order, with the hours that day keeps.
     *
     * @return Collection<int, array{date: CarbonImmutable, start_time: string, end_time: ?string, skipped: bool, differs: bool}>
     */
    public function schedule(bool $withSkipped = false): Collection
    {
        if (! $this->starts_on) {
            return collect();
        }

        $exceptions = $this->days->keyBy(fn (ParishEventDay $day) => $day->event_date->toDateString());

        return collect(CarbonPeriod::create($this->starts_on, $this->ends_on ?? $this->starts_on))
            ->map(function ($date) use ($exceptions) {
                $date = CarbonImmutable::instance($date);
                $day = $exceptions->get($date->toDateString());

                $start = $day?->start_time ?: $this->start_time;
                $end = $day?->end_time ?: $this->end_time;

                return [
                    'date' => $date,
                    'start_time' => $start,
                    'end_time' => $end,
                    'skipped' => (bool) $day?->is_skipped,
                    'differs' => (bool) $day?->is_skipped || $start !== $this->start_time || $end !== $this->end_time,
                ];
            })
            ->when(! $withSkipped, fn (Collection $days) => $days->reject(fn (array $day) => $day['skipped']))
            ->values();
    }

    /**
     * Whether any day keeps other hours or is skipped - the cue to show the
     * day-by-day list rather than one line.
     */
    public function hasIrregularDays(): bool
    {
        return $this->schedule(withSkipped: true)->contains(fn (array $day) => $day['differs']);
    }

    /**
     * "5:00 pm – 7:00 pm", or just the start when no end was given.
     */
    public static function hoursLabel(string $start, ?string $end): string
    {
        return kParishTime($start).($end ? ' – '.kParishTime($end) : '');
    }

    /**
     * The date part: "Mon 12 Oct 2026", or "Mon 12 – Wed 14 Oct 2026" across
     * days, the month and year said once where they are shared.
     */
    public function datesLabel(bool $short = false): string
    {
        $from = $this->starts_on;
        $until = $this->ends_on;

        if (! $from) {
            return '';
        }

        $day = $short ? 'D j' : 'l j';

        if (! $until || $from->isSameDay($until)) {
            return $from->format($short ? 'D j M Y' : 'l j F Y');
        }

        return match (true) {
            $from->isSameMonth($until) => $from->format($day).' – '.$until->format($short ? 'D j M Y' : 'l j F Y'),
            $from->isSameYear($until) => $from->format($short ? 'D j M' : 'l j F').' – '.$until->format($short ? 'D j M Y' : 'l j F Y'),
            default => $from->format($short ? 'D j M Y' : 'l j F Y').' – '.$until->format($short ? 'D j M Y' : 'l j F Y'),
        };
    }

    /**
     * Dates and the usual hours together, for a card or a heading.
     */
    public function whenLabel(bool $short = false): string
    {
        return $this->datesLabel($short).' · '.self::hoursLabel($this->start_time, $this->end_time);
    }

    // Relationships

    public function days(): HasMany
    {
        return $this->hasMany(ParishEventDay::class)->orderBy('event_date');
    }

    public function society(): BelongsTo
    {
        return $this->belongsTo(Society::class);
    }

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(ImageFolder::class, 'image_folder_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }
}
