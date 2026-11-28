<?php

namespace Database\Seeders;

use App\Services\SiteConfigurationService;
use Database\Seeders\Demo\DemoBannsSeeder;
use Database\Seeders\Demo\DemoClergySeeder;
use Database\Seeders\Demo\DemoEventSeeder;
use Database\Seeders\Demo\DemoHarvestSeeder;
use Database\Seeders\Demo\DemoMemberSeeder;
use Database\Seeders\Demo\DemoNewsSeeder;
use Database\Seeders\Demo\DemoOutstationSeeder;
use Database\Seeders\Demo\DemoParishSeeder;
use Illuminate\Database\Seeder;

/**
 * Invented parish life, so every public page and dashboard has something on it.
 *
 * Never called from DatabaseSeeder: the people, clergy, couples and harvest
 * figures here are made up, and on a live parish site they would read as real
 * records. Run it by hand on a local or staging copy:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Every demo account is on the demo.test domain, and every row is matched on a
 * natural key, so a second run refreshes the copy rather than doubling it.
 * Dates are worked out from today, so the events stay upcoming and the banns
 * stay inside their publication window whenever it is run.
 *
 * Model events stay on: the member number and the stored phone form are both
 * given by User's saving hook.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // if (app()->isProduction() && ! $this->command?->confirm('This writes invented people and records into a production database. Continue?')) {
        //     return;
        // }
        // some

        $seeders = [];

        if (! app(SiteConfigurationService::class)->getConfigs(raw: true)) {
            $seeders[] = SiteConfigSeeder::class;
        }

        $this->call([
            ...$seeders,
            // The demo members join these, so they must exist first. Both only
            // ever create, so running them again on a seeded install is harmless.
            ZoneSeeder::class,
            SocietySeeder::class,
            DemoMemberSeeder::class,
            DemoOutstationSeeder::class,
            DemoClergySeeder::class,
            DemoParishSeeder::class,
            DemoHarvestSeeder::class,
            DemoEventSeeder::class,
            DemoNewsSeeder::class,
            DemoBannsSeeder::class,
        ]);
    }
}
