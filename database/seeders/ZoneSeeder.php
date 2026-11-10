<?php

namespace Database\Seeders;

use App\Enums\StatusDefault;
use App\Models\Zone;
use App\Services\ZoneService;
use Illuminate\Database\Seeder;

/**
 * The parish's fourteen zones, in order. Each is only a number until the
 * parish names the streets and estates it covers.
 */
class ZoneSeeder extends Seeder
{
    public const COUNT = 14;

    public function run(): void
    {
        $service = app(ZoneService::class);

        foreach (range(1, self::COUNT) as $number) {
            $zone = Zone::query()->firstOrCreate(
                ['slug' => "zone-{$number}"],
                ['name' => "Zone {$number}", 'flow_order' => $number, 'status' => StatusDefault::ACTIVE],
            );

            // Its executive, roll and page live on a society row of its own.
            $service->syncSociety($zone);
        }
    }
}
