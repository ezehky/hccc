<?php

namespace App\Console\Commands;

use App\Services\MassBookingService;
use Illuminate\Console\Command;

class ReleaseStaleMassBookingsCommand extends Command
{
    protected $signature = 'mass:release-stale
                            {--hours=24 : How long an unpaid card booking may hold its Masses}';

    protected $description = 'Release Masses held by card bookings whose checkout failed or was abandoned';

    public function handle(): int
    {
        $released = app(MassBookingService::class)->releaseStale(max(1, (int) $this->option('hours')));

        $this->info(sprintf('Released %d unpaid booking(s).', $released));

        return self::SUCCESS;
    }
}
