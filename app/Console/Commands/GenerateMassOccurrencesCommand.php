<?php

namespace App\Console\Commands;

use App\Services\MassScheduleService;
use Illuminate\Console\Command;

class GenerateMassOccurrencesCommand extends Command
{
    protected $signature = 'mass:generate
                            {--days= : How far ahead to generate, in days. Defaults to the booking horizon}';

    protected $description = 'Lay down Mass occurrences from the recurring rules, up to the booking horizon';

    public function handle(): int
    {
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;

        $created = app(MassScheduleService::class)->generate($days);

        $this->info(sprintf('Created %d Mass occurrence(s). Existing ones were left as they were.', $created));

        return self::SUCCESS;
    }
}
