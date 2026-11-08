<?php

namespace App\Console\Commands;

use App\Services\LiturgyService;
use Illuminate\Console\Command;

class PruneLiturgyDaysCommand extends Command
{
    protected $signature = 'liturgy:prune
                            {--days= : Override the configured window (parish.liturgy_feed.keep_days), in days}
                            {--dry-run : Count what would be deleted without deleting it}';

    protected $description = 'Delete fetched liturgical days older than the retention window. Days the parish saved are kept';

    public function handle(): int
    {
        $days = $this->option('days') !== null
            ? max(1, (int) $this->option('days'))
            : (int) config('parish.liturgy_feed.keep_days', 60);

        // 0 is "keep them all", so a parish that wants the whole archive opts out
        // in the config rather than by unscheduling the command.
        if ($days < 1) {
            $this->info('Retention is off (PARISH_LITURGY_FEED_KEEP_DAYS=0); nothing pruned.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $count = app(LiturgyService::class)->pruneFetched($days, $dryRun);

        $this->info(sprintf(
            $dryRun ? 'Would prune %d fetched day(s) older than %d day(s).' : 'Pruned %d fetched day(s) older than %d day(s).',
            $count,
            $days,
        ));

        return self::SUCCESS;
    }
}
