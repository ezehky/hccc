<?php

namespace App\Console\Commands;

use App\Services\LiturgyService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class FetchLiturgyReadingsCommand extends Command
{
    protected $signature = 'liturgy:fetch
                            {--date= : Start from this date (Y-m-d) instead of today}
                            {--days= : How many days to fetch, the first included. Defaults to the configured days ahead}
                            {--refresh : Fetch again a day the feed already filled. A day the parish saved is still left alone}';

    protected $description = 'Fill the coming days\' readings, saint and commentary from the Evangelizo feed';

    public function handle(): int
    {
        // Off means off, even when run by hand: the switch is how a parish that
        // has decided to enter every day itself keeps the feed out.
        if (! config('parish.liturgy_feed.enabled')) {
            $this->warn('The readings feed is switched off (PARISH_LITURGY_FEED).');

            return self::SUCCESS;
        }

        $date = $this->option('date');
        if ($date !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $this->error('--date must be a date in the form 2026-10-21.');

            return self::INVALID;
        }

        $start = $date ? CarbonImmutable::parse($date, kParishTimezone()) : kParishNow()->startOfDay();
        $days = max(1, (int) ($this->option('days') ?? config('parish.liturgy_feed.days_ahead', 7)));
        $service = app(LiturgyService::class);
        $outcomes = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $day = $start->addDays($offset)->toDateString();
            $outcome = $service->fetchFromFeed($day, (bool) $this->option('refresh'));

            $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;

            $this->line(sprintf('  %s · %s', $day, $outcome));
        }

        $this->info(collect($outcomes)->map(fn ($count, $outcome) => "{$count} {$outcome}")->implode(', ').'.');

        // Titles, ranks and colours from the calendar, over these days and the ten before - the
        // span the hourly USCCB run may have created days in. Once a day, here,
        // so the monthly allowance is spent a request or two at a time.
        $recoloured = $service->syncCalendar($start->subDays(10)->toDateString(), $start->addDays($days - 1)->toDateString());
        $this->line($recoloured === null ? '  Calendar: no Cathople key or no answer; titles and colours stay as the feeds gave them.' : "  Calendar: {$recoloured} day(s) given their proper title, rank and colour.");

        // A failed day is retried by tomorrow's run, which fetches it again as
        // one of its days ahead - but a run where every day failed means the
        // feed is down or has moved, and the scheduler should say so.
        return ($outcomes['failed'] ?? 0) === $days ? self::FAILURE : self::SUCCESS;
    }
}
