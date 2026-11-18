<?php

namespace App\Services;

use App\Enums\StatusActivity;
use App\Models\ParishEvent;
use App\Traits\WithRichTextSanitizer;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Parish events: a run of days at usual hours, with the days that differ.
 *
 * The editor page holds the event as flat columns plus a list of exception
 * days; this turns that back into rows, and works out the starts_at/ends_at
 * instants the public lists sort and filter on. Nothing else writes them.
 */
#[Singleton]
class ParishEventService
{
    use WithRichTextSanitizer;

    /**
     * A blank event: one day, tomorrow, at the usual evening hours.
     *
     * @return array<string, mixed>
     */
    public function formDefaults(): array
    {
        $tomorrow = kParishNow()->addDay()->toDateString();

        return [
            'title' => '', 'summary' => '', 'description' => '', 'location' => '', 'live_url' => '',
            'starts_on' => $tomorrow, 'ends_on' => $tomorrow, 'start_time' => '17:00', 'end_time' => '19:00',
            'image' => null, 'society_id' => null, 'image_folder_id' => null, 'video_id' => null,
            'event_status' => StatusActivity::SCHEDULED->value, 'status' => false,
        ];
    }

    /**
     * A new event starts today or later. An existing one may keep a start that
     * has already passed - it is being corrected, not scheduled.
     */
    public function formRules(bool $isNew): array
    {
        $today = kParishNow()->toDateString();

        return [
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'location' => ['nullable', 'string', 'max:190'],
            'live_url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
            'starts_on' => ['required', 'date', ...($isNew ? ["after_or_equal:{$today}"] : [])],
            'ends_on' => ['required', 'date', 'after_or_equal:form.starts_on'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:form.start_time'],
            'image' => ['nullable', 'string', 'max:500'],
            'society_id' => ['nullable', 'integer', 'exists:societies,id'],
            'image_folder_id' => ['nullable', 'integer', 'exists:image_folders,id'],
            'video_id' => ['nullable', 'integer', 'exists:videos,id'],
            'event_status' => ['required', Rule::enum(StatusActivity::class)],
            'status' => ['boolean'],
        ];
    }

    /**
     * Rules for the day-by-day list, keyed for a $days property on the page.
     * A day's own end must still come after its own start, whichever of the
     * two it overrides.
     */
    public function dayRules(): array
    {
        return [
            'days' => ['array', 'max:366'],
            'days.*.event_date' => ['required', 'date', 'after_or_equal:form.starts_on', 'before_or_equal:form.ends_on', 'distinct'],
            'days.*.start_time' => ['nullable', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'date_format:H:i'],
            'days.*.is_skipped' => ['boolean'],
        ];
    }

    /**
     * The exception days as the editor holds them.
     *
     * @return array<int, array{event_date: string, start_time: ?string, end_time: ?string, is_skipped: bool}>
     */
    public function formDays(ParishEvent $event): array
    {
        return $event->days->map(fn ($day) => [
            'event_date' => $day->event_date->toDateString(),
            'start_time' => $day->start_time,
            'end_time' => $day->end_time,
            'is_skipped' => (bool) $day->is_skipped,
        ])->all();
    }

    /**
     * A day's hours, after its overrides, that end no later than they start.
     *
     * @param  array<int, array<string, mixed>>  $days
     * @return array<int, string> Dates whose hours do not make sense.
     */
    public function invalidDays(array $days, string $startTime, ?string $endTime): array
    {
        return collect($days)
            ->reject(fn (array $day) => ! empty($day['is_skipped']))
            ->filter(function (array $day) use ($startTime, $endTime) {
                $start = $day['start_time'] ?: $startTime;
                $end = $day['end_time'] ?: $endTime;

                return $end !== null && $end <= $start;
            })
            ->pluck('event_date')
            ->all();
    }

    /**
     * Write the event's derived columns and its exception days.
     *
     * Called with the model already filled from the form and not yet saved, so
     * the page's activity log still sees what changed. A day that keeps the
     * usual hours and is not skipped is not an exception and is not stored;
     * neither is a day that falls outside the event's dates any more.
     *
     * @param  array<int, array<string, mixed>>  $days
     */
    public function save(ParishEvent $event, array $days): ParishEvent
    {
        $event->description = filled($event->description) ? $this->sanitize($event->description) : null;
        $event->slug = $event->slug ?: kSlug($event->title).'-'.substr(md5(uniqid()), 0, 5);

        $from = CarbonImmutable::parse($event->starts_on)->toDateString();
        $until = CarbonImmutable::parse($event->ends_on)->toDateString();

        $exceptions = collect($days)
            ->filter(fn (array $day) => $day['event_date'] >= $from && $day['event_date'] <= $until)
            ->map(fn (array $day) => [
                'event_date' => $day['event_date'],
                'start_time' => filled($day['start_time'] ?? null) && $day['start_time'] !== $event->start_time ? $day['start_time'] : null,
                'end_time' => filled($day['end_time'] ?? null) && $day['end_time'] !== $event->end_time ? $day['end_time'] : null,
                'is_skipped' => (bool) ($day['is_skipped'] ?? false),
            ])
            ->filter(fn (array $day) => $day['is_skipped'] || $day['start_time'] || $day['end_time'])
            ->unique('event_date')
            ->sortBy('event_date')
            ->values();

        return DB::transaction(function () use ($event, $exceptions, $from, $until) {
            // The first and last days that actually run, as instants. A skipped
            // first day must not make the event look as if it started then.
            $running = collect(CarbonPeriod::create($from, $until))
                ->map(fn ($date) => $date->toDateString())
                ->reject(fn (string $date) => (bool) ($exceptions->firstWhere('event_date', $date)['is_skipped'] ?? false))
                ->values();

            $first = $running->first() ?? $from;
            $last = $running->last() ?? $until;

            $firstDay = $exceptions->firstWhere('event_date', $first);
            $lastDay = $exceptions->firstWhere('event_date', $last);

            $firstStart = ($firstDay['start_time'] ?? null) ?: $event->start_time;
            $event->starts_at = kParishDate($first.' '.$firstStart);

            $lastEnd = ($lastDay['end_time'] ?? null) ?: $event->end_time;
            $event->ends_at = $lastEnd ? kParishDate($last.' '.$lastEnd) : null;

            $event->save();

            $event->days()->delete();
            $event->days()->createMany($exceptions->all());

            return $event->load('days');
        });
    }
}
