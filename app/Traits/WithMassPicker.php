<?php

namespace App\Traits;

use App\Services\MassScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Finding the Masses an intention is offered at: one date, one week, or a run
 * of dates, narrowed by weekday and by Mass time.
 *
 * The public booking page and the office entry share it, so a parishioner and
 * the staff member entering for them are given the same choices. What happens
 * to the Masses found - ticked in a list, added to a basket - is the page's own.
 *
 *     $this->initMassPicker(kParishNow()->toDateString());   // in mount()
 *     ...$this->massPickerRules(),                            // in rules()
 *     $this->matchingMasses();                                // the occurrences found
 *
 * A range never means "every Mass in it": only the weekdays and times chosen are
 * found, and an empty weekday choice finds nothing.
 */
trait WithMassPicker
{
    /** "single", "week" or "range". */
    public string $mode = 'single';

    public string $single_date = '';

    public string $range_from = '';

    public string $range_until = '';

    /** @var array<int, string> */
    public array $weekdays = [];

    /** @var array<int, string> */
    public array $times = [];

    /** "all" takes every Mass time on the chosen days; "specific" narrows to $times. */
    public string $time_mode = 'all';

    /**
     * Fill whatever a restored draft left empty, starting the search on $from.
     */
    protected function initMassPicker(string $from): void
    {
        $this->single_date = $this->single_date ?: $from;
        $this->range_from = $this->range_from ?: $from;
        $this->range_until = $this->range_until ?: CarbonImmutable::parse($from)->addDays(27)->toDateString();
    }

    protected function massPickerRules(): array
    {
        return match ($this->mode) {
            'single' => ['single_date' => ['required', 'date']],
            'week' => [
                'range_from' => ['required', 'date'],
                'weekdays' => ['required', 'array', 'min:1'],
            ],
            default => [
                'range_from' => ['required', 'date'],
                'range_until' => ['required', 'date', 'after_or_equal:range_from'],
                'weekdays' => ['required', 'array', 'min:1'],
            ],
        };
    }

    /**
     * The usual times across the week, for the time filter.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function usualTimes(): array
    {
        return app(MassScheduleService::class)->weeklyTemplate()->flatten()->pluck('start_time')->unique()->sort()->values()->all();
    }

    /**
     * The real occurrences matching the current choice, cancelled ones included -
     * whether one can be booked is for the page to say.
     */
    protected function matchingMasses(): Collection
    {
        $schedule = app(MassScheduleService::class);

        if ($this->mode === 'single') {
            return $this->single_date ? $schedule->forDate($this->single_date) : collect();
        }

        return $this->validRange()
            ? $schedule->inRange($this->range_from, $this->rangeUntil(), array_map('intval', $this->weekdays), $this->time_mode === 'specific' ? $this->times : [])
            : collect();
    }

    /**
     * The day shortcuts beside the weekday buttons: every day, Monday to
     * Friday, or the weekend.
     */
    public function pickDays(string $preset): void
    {
        $this->weekdays = match ($preset) {
            'weekdays' => ['1', '2', '3', '4', '5'],
            'weekend' => ['6', '0'],
            default => ['1', '2', '3', '4', '5', '6', '0'],
        };

        $this->massPickerChanged();
    }

    /**
     * Runs whenever the search changes. A page whose ticks came from the old
     * search clears them here.
     */
    protected function massPickerChanged(): void {}

    public function updatedWithMassPicker(string $property): void
    {
        if (! \in_array(explode('.', $property)[0], ['mode', 'single_date', 'range_from', 'range_until', 'weekdays', 'times', 'time_mode'], true)) {
            return;
        }

        // A week means the whole week until the person narrows it.
        if ($property === 'mode' && $this->mode === 'week' && $this->weekdays === []) {
            $this->weekdays = ['1', '2', '3', '4', '5', '6', '0'];
        }

        $this->massPickerChanged();
    }

    /**
     * The last day searched: six days after the start for a week, the chosen
     * end date otherwise.
     */
    protected function rangeUntil(): string
    {
        if ($this->mode !== 'week') {
            return $this->range_until;
        }

        try {
            return CarbonImmutable::parse($this->range_from)->addDays(6)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    protected function validRange(): bool
    {
        try {
            $from = CarbonImmutable::parse($this->range_from);
            $until = CarbonImmutable::parse($this->rangeUntil());
        } catch (\Throwable) {
            return false;
        }

        return $until->gte($from) && $from->diffInDays($until) <= 366;
    }
}
