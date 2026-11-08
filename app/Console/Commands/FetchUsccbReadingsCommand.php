<?php

namespace App\Console\Commands;

use App\Services\LiturgyService;
use Illuminate\Console\Command;

class FetchUsccbReadingsCommand extends Command
{
    protected $signature = 'liturgy:fetch-usccb';

    protected $description = 'Lay the USCCB\'s readings (psalm refrains, Alleluia verse) over the last ten days. Days the parish saved are left alone';

    public function handle(): int
    {
        if (! config('parish.liturgy_feed.usccb.enabled')) {
            $this->warn('The USCCB feed is switched off (PARISH_LITURGY_USCCB).');

            return self::SUCCESS;
        }

        $outcomes = app(LiturgyService::class)->fetchFromUsccb();

        if ($outcomes === null) {
            $this->error('The USCCB feed could not be read.');

            return self::FAILURE;
        }

        foreach ($outcomes as $date => $outcome) {
            $this->line(sprintf('  %s · %s', $date, $outcome));
        }

        $this->info(collect($outcomes)->countBy()->map(fn ($count, $outcome) => "{$count} {$outcome}")->implode(', ').'.');

        return self::SUCCESS;
    }
}
