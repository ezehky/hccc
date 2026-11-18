<?php

namespace Database\Seeders;

use App\Enums\GateAccessEnum;
use App\Models\Role;
use App\Services\MassScheduleService;
use App\Services\RoleService;
use Illuminate\Database\Seeder;

/**
 * What the parish system cannot start without - and nothing it should not.
 *
 * The standard Mass week is the one schedule the parish supplied, so it is
 * seeded and its occurrences generated. The fourteen zones and the usual
 * Nigerian parish societies are seeded unpublished, and each sacrament gets a
 * draft of the usual requirements - unpublished too, because the parish office
 * checks every line against what this parish asks before it goes live. The
 * prayer book is seeded published: the texts are the Church's, not the parish's.
 * The starter catechism is seeded unpublished, like the sacrament drafts: it is
 * teaching in the parish's name, and the priest or catechist reads it first. The
 * staff roles are created with sensible gates the first time only; re-seeding
 * never hands back access an administrator took away.
 *
 * The popes are seeded published from the Holy See's own list (PopeSeeder).
 * No other clergy, and no contacts, bank details, offering amounts or harvest figures are
 * seeded. Those stay empty until the parish supplies them.
 */
class ParishSeeder extends Seeder
{
    /**
     * @var array<string, array{description: string, gates: array<string, GateAccessEnum>}>
     */
    protected const ROLES = [
        'Catechist' => [
            'description' => 'Today\'s intentions, Mass bookings, office entry, the Mass schedule and Learn the faith. Verifying transfers needs Finance as well.',
            'gates' => [
                'mass' => GateAccessEnum::FULL,
                'parish.teachings' => GateAccessEnum::FULL,
                'office.services' => GateAccessEnum::VIEW,
            ],
        ],
        'Parish office' => [
            'description' => 'Appointments, office hours, sacraments and banns. Read-only on today\'s intentions.',
            'gates' => [
                'office' => GateAccessEnum::FULL,
                'parish.sacraments' => GateAccessEnum::MODIFY,
                'parish.banns' => GateAccessEnum::FULL,
                'societies.registrations' => GateAccessEnum::FULL,
                'parish.programmes' => GateAccessEnum::FULL,
                'parish.knighthood-banns' => GateAccessEnum::FULL,
                'mass.today' => GateAccessEnum::VIEW,
            ],
        ],
        'Media' => [
            'description' => 'Announcements review, events, news, galleries, videos and the editorial pages. No finance, no intentions.',
            'gates' => [
                'parish.notices' => GateAccessEnum::FULL,
                'parish.events' => GateAccessEnum::FULL,
                'parish.clergy' => GateAccessEnum::FULL,
                'parish.outstations' => GateAccessEnum::FULL,
                'parish.history' => GateAccessEnum::FULL,
                'parish.vacancies' => GateAccessEnum::FULL,
                'mass.prayers' => GateAccessEnum::FULL,
                'mass.homilies' => GateAccessEnum::FULL,
                'parish.teachings' => GateAccessEnum::FULL,
                'parish.projects' => GateAccessEnum::MODIFY,
                'content' => GateAccessEnum::FULL,
            ],
        ],
        'Finance' => [
            'description' => 'The parish ledger, transfer review, manual receipts, harvest levies and reports.',
            'gates' => [
                'finance' => GateAccessEnum::FULL,
                'harvest' => GateAccessEnum::FULL,
                'mass.bookings' => GateAccessEnum::VIEW,
                'finance.transactions' => GateAccessEnum::VIEW,
                'finance.payments' => GateAccessEnum::VIEW,
            ],
        ],
    ];

    public function run(): void
    {
        $service = app(RoleService::class);

        foreach (self::ROLES as $name => $definition) {
            if (Role::query()->where('slug', str($name)->slug())->exists()) {
                continue;
            }

            $role = $service->create($name, $definition['description']);
            $role->gates = array_map(fn (GateAccessEnum $access) => $access->value, $definition['gates']);
            $role->save();
        }

        $this->call([
            ZoneSeeder::class,
            SocietySeeder::class,
            SacramentSeeder::class,
            IntentionTypeSeeder::class,
            PrayerSeeder::class,
            TeachingSeeder::class,
            PopeSeeder::class,
        ]);

        $schedule = app(MassScheduleService::class);
        $schedule->seedStandardRules();
        $schedule->generate();
    }
}
