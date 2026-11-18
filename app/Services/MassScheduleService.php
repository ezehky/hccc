<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\ProgrammeGroupEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusMassBooking;
use App\Enums\StatusMassOccurrence;
use App\Models\MassOccurrence;
use App\Models\MassRule;
use App\Models\Outstation;
use App\Models\ParishProgramme;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Mass schedule: recurring rules, the concrete occurrences generated from
 * them, and the dated overrides that change an occurrence without touching the
 * rule behind it.
 *
 * Everything people book is an occurrence. A rule only ever answers "what does
 * a normal week look like", which is why changing next Monday's time is an
 * edit to one occurrence here, and changing every Monday is a rule edit
 * followed by a regenerate that leaves already-moved occurrences alone.
 */
#[Singleton]
class MassScheduleService
{
    /**
     * The confession and adoration rows of the parish programme, for the Mass
     * times page and - given a date - the homepage's "today" box, which then
     * only shows what holds that day (a monthly adoration only on its Friday).
     *
     * The shape is the one the old settings rows had, so the pages that print
     * it did not change: a title, the schedule as words, and a note carrying
     * the time and the place.
     *
     * @return Collection<int, array{title: string, day_label: string, note: string}>
     */
    public function confessionSchedule(?CarbonInterface $date = null): Collection
    {
        $groups = [ProgrammeGroupEnum::CONFESSION, ProgrammeGroupEnum::ADORATION];
        $service = app(ParishProgrammeService::class);

        $rows = $date
            ? $service->onDate($date, $groups)
            : $service->bySection()->only(array_map(fn (ProgrammeGroupEnum $group) => $group->value, $groups))->flatten(1);

        return $rows->map(fn (ParishProgramme $programme) => [
            'title' => $programme->title,
            'day_label' => $programme->scheduleLabel(),
            'note' => collect([$programme->timeLabel(), $programme->placeLabel()])->filter()->join(' · '),
        ])->values();
    }

    /**
     * The parish's standard week, as supplied for the build: weekdays 06:00 and
     * 18:00, Saturday 06:00, Sunday 06:00, 08:00, 10:00 and 18:00.
     *
     * @var array<int, array<int, string>>
     */
    public const STANDARD_WEEK = [
        0 => ['06:00', '08:00', '10:00', '18:00'],
        1 => ['06:00', '18:00'],
        2 => ['06:00', '18:00'],
        3 => ['06:00', '18:00'],
        4 => ['06:00', '18:00'],
        5 => ['06:00', '18:00'],
        6 => ['06:00'],
    ];

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // RULES

    /**
     * Lay down the standard week. Only ever creates: a rule an administrator
     * switched off stays off however many times this runs.
     */
    public function seedStandardRules(): int
    {
        $created = 0;

        foreach (self::STANDARD_WEEK as $weekday => $times) {
            foreach ($times as $time) {
                $rule = MassRule::query()->firstOrCreate(
                    ['outstation_id' => null, 'weekday' => $weekday, 'start_time' => $time],
                    ['status' => StatusDefault::ACTIVE],
                );

                $created += (int) $rule->wasRecentlyCreated;
            }
        }

        return $created;
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // GENERATION

    /**
     * Create the occurrences the active rules imply, from today to the horizon.
     *
     * Idempotent on (rule, date): an occurrence that already exists is left as
     * it is, moved or cancelled, so running this twice - or after an override -
     * can never duplicate a Mass or quietly undo a change. Past dates are never
     * touched.
     */
    public function generate(?int $days = null, ?CarbonImmutable $from = null): int
    {
        $days ??= (int) config('parish.mass.horizon_days', 120);
        $from = ($from ?? kParishNow())->startOfDay();
        $until = $from->addDays($days);

        $rules = MassRule::query()->active()->get();
        $created = 0;

        // What already exists in the window, keyed "rule|date". Read once rather
        // than asked per date, and compared as plain dates so the stored format of
        // the column never decides whether a Mass is a duplicate.
        $existing = MassOccurrence::query()
            ->whereNotNull('mass_rule_id')
            ->whereDate('mass_date', '>=', $from->toDateString())
            ->whereDate('mass_date', '<=', $until->toDateString())
            ->get(['mass_rule_id', 'mass_date'])
            ->mapWithKeys(fn (MassOccurrence $occurrence) => [$occurrence->mass_rule_id.'|'.$occurrence->mass_date->toDateString() => true]);

        for ($date = $from; $date->lte($until); $date = $date->addDay()) {
            foreach ($rules->where('weekday', $date->dayOfWeek) as $rule) {
                if ($rule->effective_from && $date->lt($rule->effective_from)) {
                    continue;
                }

                if ($rule->effective_until && $date->gt($rule->effective_until)) {
                    continue;
                }

                if (isset($existing[$rule->id.'|'.$date->toDateString()])) {
                    continue;
                }

                MassOccurrence::query()->create([
                    'mass_rule_id' => $rule->id,
                    'outstation_id' => $rule->outstation_id,
                    'mass_date' => $date->toDateString(),
                    'start_time' => $rule->start_time,
                    'original_time' => $rule->start_time,
                    'starts_at' => $this->instant($date->toDateString(), $rule->start_time),
                    'capacity' => $rule->capacity,
                    'status' => StatusMassOccurrence::SCHEDULED,
                ]);

                $created++;
            }
        }

        return $created;
    }

    /**
     * A parish wall-clock time on a date, as the UTC instant stored beside it.
     */
    public function instant(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}", kParishTimezone())->utc();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // READING

    /**
     * The effective Masses on one parish date, cancelled ones included so a
     * schedule can say so rather than silently dropping them.
     *
     * @return Collection<int, MassOccurrence>
     */
    public function forDate(string $date): Collection
    {
        return MassOccurrence::query()->onDate($date)->chronological()->get();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // HOMILIES

    /**
     * Published homilies, newest Mass first, with what their cards draw.
     */
    public function homilies(): Builder
    {
        return MassOccurrence::query()->withPublicHomily()->with('video', 'homilist.user:id,name,vocation');
    }

    /**
     * The published homilies either side of this one by Mass date and time:
     * [the one before, the one after]. Either is null at an end.
     *
     * @return array{0: ?MassOccurrence, 1: ?MassOccurrence}
     */
    public function homilyNeighbours(MassOccurrence $mass): array
    {
        $date = $mass->mass_date->toDateString();

        $before = $this->homilies()
            ->where(fn ($query) => $query->whereDate('mass_date', '<', $date)
                ->orWhere(fn ($same) => $same->whereDate('mass_date', $date)->where('start_time', '<', $mass->start_time)))
            ->first();

        $after = MassOccurrence::query()->withPublicHomily()->reorder()
            ->where(fn ($query) => $query->whereDate('mass_date', '>', $date)
                ->orWhere(fn ($same) => $same->whereDate('mass_date', $date)->where('start_time', '>', $mass->start_time)))
            ->orderBy('mass_date')->orderBy('start_time')
            ->first();

        return [$before, $after];
    }

    /**
     * Today's Mass with a livestream link, the soonest still to start first -
     * what the homepage's Watch Live button opens.
     */
    public function liveToday(): ?MassOccurrence
    {
        $masses = MassOccurrence::query()->onDate(kParishNow()->toDateString())->whereNotNull('live_url')->chronological()->get()
            ->filter(fn (MassOccurrence $mass) => $mass->isLiveToday());

        // The Mass on now or next; failing that, the last one of the day.
        return $masses->first(fn (MassOccurrence $mass) => $mass->starts_at->addHours(2)->isFuture()) ?? $masses->last();
    }

    /**
     * The most recent published homily with a recording - the one the
     * homepage's Watch Homily button plays. Null when there is none, and the
     * button keeps its ordinary link.
     */
    public function latestHomilyVideo(): ?MassOccurrence
    {
        return $this->homilies()->whereNotNull('video_id')->whereHas('video', fn ($query) => $query->active())->first();
    }

    /**
     * Upcoming dates that differ from the template: moved, cancelled or added.
     *
     * @return Collection<int, MassOccurrence>
     */
    public function upcomingExceptions(int $days = 30): Collection
    {
        $today = kParishNow()->toDateString();

        return MassOccurrence::query()
            ->whereDate('mass_date', '>=', $today)
            ->whereDate('mass_date', '<=', kParishNow()->addDays($days)->toDateString())
            ->where(fn ($query) => $query
                ->where('status', StatusMassOccurrence::CANCELLED)
                ->orWhere('is_special', true)
                ->orWhereColumn('start_time', '!=', 'original_time'))
            ->chronological()
            ->get();
    }

    /**
     * The standard week, grouped by weekday, for the public schedule.
     *
     * @return Collection<int, Collection<int, MassRule>>
     */
    public function weeklyTemplate(?int $outstationId = null): Collection
    {
        return MassRule::query()->active()->atChurch($outstationId)->inWeekOrder()->get()->groupBy('weekday');
    }

    /**
     * The standard week church by church, the parish church first: one entry per
     * church that has any Mass on it, each with its week grouped by weekday.
     *
     * @return Collection<int, array{name: string, outstation: ?Outstation, week: Collection<int, Collection<int, MassRule>>}>
     */
    public function weeklyByChurch(): Collection
    {
        $rules = MassRule::query()->active()->with('outstation')->inWeekOrder()->get()
            // A hidden outstation's Masses are not advertised.
            ->filter(fn (MassRule $rule) => ! $rule->outstation || $rule->outstation->status->isActive());

        $churches = collect([[
            'name' => app(OutstationService::class)->parishChurchLabel(),
            'outstation' => null,
            'week' => $rules->whereNull('outstation_id')->groupBy('weekday'),
        ]]);

        foreach (app(OutstationService::class)->published() as $outstation) {
            $churches->push([
                'name' => $outstation->name,
                'outstation' => $outstation,
                'week' => $rules->where('outstation_id', $outstation->id)->groupBy('weekday'),
            ]);
        }

        return $churches->filter(fn (array $church) => $church['week']->isNotEmpty())->values();
    }

    /**
     * After a rule is moved to another church, its future dates follow it. Dates
     * already past stay where they were said.
     */
    public function relocateFutureOccurrences(MassRule $rule): int
    {
        return MassOccurrence::query()
            ->where('mass_rule_id', $rule->id)
            ->whereDate('mass_date', '>=', kParishNow()->toDateString())
            ->update(['outstation_id' => $rule->outstation_id]);
    }

    /**
     * Occurrences inside an inclusive date range on the chosen weekdays, and -
     * where given - at the chosen usual times.
     *
     * Times are matched against the original time, so a Monday 06:00 that has
     * been moved to 07:00 is still found by "Mondays at 06:00" and comes back
     * flagged as moved for the person to include or leave out. A range never
     * means every day: no weekday chosen, nothing found.
     *
     * @param  array<int, int>  $weekdays
     * @param  array<int, string>  $times
     * @return Collection<int, MassOccurrence>
     */
    public function inRange(string $from, string $until, array $weekdays, array $times = []): Collection
    {
        if ($weekdays === []) {
            return collect();
        }

        return MassOccurrence::query()
            ->whereDate('mass_date', '>=', $from)
            ->whereDate('mass_date', '<=', $until)
            ->chronological()
            ->get()
            ->filter(fn (MassOccurrence $occurrence) => \in_array($occurrence->mass_date->dayOfWeek, $weekdays, true))
            ->filter(fn (MassOccurrence $occurrence) => $times === []
                || \in_array($occurrence->original_time ?? $occurrence->start_time, $times, true)
                || \in_array($occurrence->start_time, $times, true))
            ->values();
    }

    /**
     * Why an occurrence cannot take another intention right now, or null when it
     * can. Checked on preview and checked again, under a lock, on submission.
     */
    public function unavailableReason(MassOccurrence $occurrence, ?int $taken = null): ?string
    {
        if ($occurrence->status->isCancelled()) {
            return 'This Mass has been cancelled.';
        }

        if ($occurrence->status->isCompleted()) {
            return 'This Mass has already been said.';
        }

        $cutoff = (int) config('parish.mass.cutoff_hours', 12);

        if ($occurrence->starts_at->lte(now()->addHours($cutoff))) {
            return "Bookings close {$cutoff} hours before Mass.";
        }

        if ($occurrence->mass_date->gt(kParishNow()->addDays((int) config('parish.mass.horizon_days', 120)))) {
            return 'This date is beyond the booking window.';
        }

        if ($occurrence->capacity !== null) {
            $taken ??= $this->takenCount($occurrence);

            if ($taken >= $occurrence->capacity) {
                return 'This Mass has no more room for intentions.';
            }
        }

        return null;
    }

    public function takenCount(MassOccurrence $occurrence): int
    {
        return $occurrence->items()->whereIn('status', StatusMassBooking::active())->count();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // OVERRIDES

    /**
     * The occurrences an override would touch, with how many active intentions
     * each carries, for the preview the operator confirms.
     *
     * @param  array<int, string>  $dates  Explicit dates, or empty to use the range.
     *                                     The church is a picker value: null for every church, "" for the parish
     *                                     church, else an outstation's id.
     * @param  array<int, int>  $weekdays
     * @return Collection<int, MassOccurrence>
     */
    public function overrideTargets(array $dates, ?string $from, ?string $until, array $weekdays, ?string $time, ?string $church = null): Collection
    {
        $query = MassOccurrence::query()->chronological()->withCount([
            'items as active_items_count' => fn ($items) => $items->whereIn('status', StatusMassBooking::active()),
        ]);

        if ($dates !== []) {
            $query->whereIn(DB::raw('date(mass_date)'), $dates);
        } elseif ($from && $until) {
            $query->whereDate('mass_date', '>=', $from)->whereDate('mass_date', '<=', $until);
        } else {
            return collect();
        }

        // The past is not rewritten.
        $query->whereDate('mass_date', '>=', kParishNow()->toDateString());

        if ($church !== null) {
            $query->where('outstation_id', app(OutstationService::class)->idFrom($church));
        }

        return $query->get()
            ->filter(fn (MassOccurrence $occurrence) => $weekdays === [] || \in_array($occurrence->mass_date->dayOfWeek, $weekdays, true))
            ->filter(fn (MassOccurrence $occurrence) => ! $time || $occurrence->start_time === $time || $occurrence->original_time === $time)
            ->values();
    }

    /**
     * Move the given occurrences to a new time. The id stays, so every intention
     * on the Mass stays with it; the original time is kept for the notice.
     *
     * All or nothing: a clash with another Mass at the new time stops the whole
     * batch and says which date clashed. Only a Mass in the same church clashes.
     *
     * @param  Collection<int, MassOccurrence>  $targets
     */
    public function moveTo(Collection $targets, string $newTime, ?string $note = null): string|int
    {
        // Every target is checked before any is written, so a clash on the last
        // date cannot leave the first few already moved.
        foreach ($targets as $occurrence) {
            $clash = MassOccurrence::query()
                ->whereKeyNot($occurrence->id)
                ->where('outstation_id', $occurrence->outstation_id)
                ->whereDate('mass_date', $occurrence->mass_date->toDateString())
                ->where('start_time', $newTime)
                ->where('status', StatusMassOccurrence::SCHEDULED)
                ->exists();

            if ($clash) {
                return 'There is already a Mass at '.kParishTime($newTime).' on '.$occurrence->mass_date->format('j M Y').'. Nothing was changed.';
            }
        }

        return DB::transaction(function () use ($targets, $newTime, $note) {
            foreach ($targets as $occurrence) {
                $occurrence->original_time ??= $occurrence->start_time;
                $occurrence->start_time = $newTime;
                $occurrence->starts_at = $this->instant($occurrence->mass_date->toDateString(), $newTime);
                $occurrence->note = $note ?: 'Moved from '.kParishTime($occurrence->original_time).'.';
                $occurrence->save();
            }

            $this->log('moved '.$targets->count().' Mass(es) to '.kParishTime($newTime), $note);

            return $targets->count();
        });
    }

    /**
     * Cancel the given occurrences. Their intentions are not moved anywhere -
     * a cancelled Mass leaves its bookings visible to staff to resolve with the
     * people who made them.
     *
     * @param  Collection<int, MassOccurrence>  $targets
     */
    public function cancel(Collection $targets, string $reason): int
    {
        DB::transaction(function () use ($targets, $reason) {
            foreach ($targets as $occurrence) {
                $occurrence->status = StatusMassOccurrence::CANCELLED;
                $occurrence->note = $reason;
                $occurrence->save();
            }
        });

        $this->log('cancelled '.$targets->count().' Mass(es)', $reason);

        return $targets->count();
    }

    /**
     * Put a cancelled or moved occurrence back as the rule has it.
     */
    public function restore(MassOccurrence $occurrence): void
    {
        $occurrence->status = StatusMassOccurrence::SCHEDULED;

        if ($occurrence->original_time) {
            $occurrence->start_time = $occurrence->original_time;
            $occurrence->starts_at = $this->instant($occurrence->mass_date->toDateString(), $occurrence->original_time);
        }

        $occurrence->note = null;
        $occurrence->save();

        $this->log('restored the Mass of '.$occurrence->label());
    }

    /**
     * A one-off Mass that belongs to no rule - a feast, a funeral, a jubilee.
     */
    public function addSpecial(string $date, string $time, ?string $title = null, ?int $capacity = null, ?int $outstationId = null): MassOccurrence
    {
        $occurrence = MassOccurrence::query()->create([
            'outstation_id' => $outstationId,
            'mass_date' => $date,
            'start_time' => $time,
            'starts_at' => $this->instant($date, $time),
            'is_special' => true,
            'title' => $title,
            'capacity' => $capacity,
            'status' => StatusMassOccurrence::SCHEDULED,
        ]);

        $this->log('added a special Mass on '.$occurrence->label());

        return $occurrence;
    }

    /**
     * Take a special Mass off the schedule altogether.
     *
     * Only while nobody has booked an intention for it, whatever became of the
     * booking: the booking items hold the occurrence with a restricting key, and
     * an intention somebody paid for must keep the Mass it was offered at. A
     * special Mass with bookings is cancelled instead, which keeps them visible.
     */
    public function deleteSpecial(MassOccurrence $occurrence): ?string
    {
        if (! $occurrence->is_special) {
            return 'Only a special Mass can be deleted. A recurring Mass is cancelled or changed on its rule.';
        }

        if ($occurrence->items()->exists()) {
            return 'Intentions have been booked for this Mass, so it can only be cancelled.';
        }

        $label = $occurrence->label();
        $occurrence->delete();

        $this->log('deleted the special Mass of '.$label);

        return null;
    }

    protected function log(string $what, ?string $reason = null): void
    {
        if (! auth()->check()) {
            return;
        }

        app(ActivityLogService::class)->logActivity(
            ActivityActionEnum::MASS_SCHEDULE_CHANGE,
            $what.($reason ? " - {$reason}" : ''),
        );
    }
}
