<?php

namespace Database\Seeders;

use App\Services\LiturgyService;
use Illuminate\Database\Seeder;

/**
 * The first fill of the liturgical days, so a fresh install has readings on
 * its first page view rather than after the scheduler's first night.
 *
 * It is the scheduled fetches run once, not data of its own, in the order
 * that leaves every day whole: Evangelizo first - readings, saint and
 * reflection - for the ten days the USCCB feed carries and the days ahead;
 * then the USCCB's readings laid over the days it has; then the calendar's
 * titles, ranks and colours. Unlike the other seeders it goes to the network,
 * so it never fails the seed - an install with no connection simply starts
 * empty, and the scheduler fills it. Re-running is safe: a day already there
 * is kept, and a day the parish saved is never touched.
 *
 *     php artisan db:seed --class=LiturgySeeder
 */
class LiturgySeeder extends Seeder
{
    public function run(): void
    {
        $service = app(LiturgyService::class);
        $today = kParishNow()->startOfDay();
        $from = $today->subDays(10);
        $until = $today->addDays(max(1, (int) config('parish.liturgy_feed.days_ahead', 7)) - 1);

        if (config('parish.liturgy_feed.enabled')) {
            $outcomes = [];

            for ($day = $from; $day <= $until; $day = $day->addDay()) {
                $outcome = $service->fetchFromFeed($day->toDateString());
                $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
            }

            $this->command?->info('Evangelizo: '.collect($outcomes)->map(fn ($count, $outcome) => "{$count} {$outcome}")->implode(', ').'.');
        }

        if (config('parish.liturgy_feed.usccb.enabled')) {
            $usccb = $service->fetchFromUsccb();

            $this->command?->info($usccb === null
                ? 'USCCB feed unreachable; the hourly run will fill it.'
                : 'USCCB: '.collect($usccb)->countBy()->map(fn ($count, $outcome) => "{$count} {$outcome}")->implode(', ').'.');
        }

        $synced = $service->syncCalendar($from->toDateString(), $until->toDateString());

        $this->command?->info($synced === null
            ? 'Calendar: no Cathople key or no answer; titles and colours stay as the feeds gave them.'
            : "Calendar: {$synced} day(s) given their proper title, rank and colour.");
    }
}
