<?php

namespace Database\Seeders\Demo;

use App\Enums\SocietyGroupEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusMembership;
use App\Enums\StatusRegistration;
use App\Models\MassRule;
use App\Models\Outstation;
use App\Models\ParishProgramme;
use App\Models\ParishRegistration;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Services\MassScheduleService;
use App\Services\MemberService;

// Two outstations with Masses, a catechist and executive, members, a station
// society, and pending registrations - so every church filter has data.
class DemoOutstationSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $admin = $this->admin();

        $stations = [
            [
                'name' => "St. Joseph's Chapel", 'slug' => 'st-josephs-chapel', 'address' => 'Beside the village square', 'flow_order' => 1,
                'masses' => [[0, '07:00'], [0, '09:00'], [3, '18:00']],
                'officers' => [['samuel.okonkwo', SocietyOfficerEnum::CATECHIST], ['chioma.obi', SocietyOfficerEnum::SECRETARY]],
                'members' => ['samuel.okonkwo', 'chioma.obi', 'kelechi.anyanwu', 'maryjane.effiong'],
                'society' => ['CWO St. Joseph\'s', 'cwo-st-josephs', SocietyGroupEnum::SOCIETY, ['chioma.obi']],
            ],
            [
                'name' => 'Holy Trinity Station', 'slug' => 'holy-trinity-station', 'address' => 'Along the market road', 'flow_order' => 2,
                'masses' => [[0, '08:00'], [5, '18:00']],
                'officers' => [['tunde.bakare', SocietyOfficerEnum::CATECHIST], ['victor.ike', SocietyOfficerEnum::TREASURER]],
                'members' => ['tunde.bakare', 'victor.ike', 'blessing.akpan'],
                'society' => ['Holy Trinity Youth', 'cyon-holy-trinity', SocietyGroupEnum::YOUTH, ['victor.ike']],
            ],
        ];

        foreach ($stations as $data) {
            $outstation = Outstation::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'address' => $data['address'],
                'description' => '<p>An outstation of '.e($this->parishName()).', served by the parish clergy and a resident catechist.</p>',
                'flow_order' => $data['flow_order'],
                'status' => true,
            ]);
            $community = $outstation->community;

            foreach ($data['masses'] as [$weekday, $time]) {
                MassRule::query()->firstOrCreate(
                    ['outstation_id' => $outstation->id, 'weekday' => $weekday, 'start_time' => $time],
                    ['status' => true],
                );
            }

            foreach ($data['members'] as $handle) {
                if ($user = $this->member($handle)) {
                    $this->join($community, $user->id, $admin?->id);
                }
            }

            foreach ($data['officers'] as [$handle, $role]) {
                if (! $user = $this->member($handle)) {
                    continue;
                }

                SocietyOfficer::query()->updateOrCreate(
                    ['society_id' => $community->id, 'user_id' => $user->id, 'officer_role' => $role],
                    ['starts_on' => $this->today()->subYear()->startOfYear(), 'ends_on' => null, 'can_manage_members' => true, 'appointed_by' => $admin?->id],
                );
            }

            [$name, $slug, $group, $handles] = $data['society'];
            $society = Society::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'society_group' => $group,
                'outstation_id' => $outstation->id,
                'summary' => "Meets at {$outstation->name}.",
                'meeting_schedule' => 'Second Sunday, after Mass',
                'status' => true,
            ]);

            foreach ($handles as $handle) {
                if ($user = $this->member($handle)) {
                    $this->join($society, $user->id, $admin?->id);
                }
            }
        }

        app(MassScheduleService::class)->generate();

        $this->seedRegistrations();
        $this->seedProgrammes();
    }

    protected function seedProgrammes(): void
    {
        $joseph = Outstation::query()->where('slug', 'st-josephs-chapel')->value('id');
        $trinity = Outstation::query()->where('slug', 'holy-trinity-station')->value('id');

        // [title, group, repeat, weekdays|[week, weekday], from, until, church, venue, audience, online]
        $rows = [
            ['Confession', 'confession', 'weekly', [6], '09:00', null, null, null, null, null],
            ['Confession', 'confession', 'weekly', [1, 2, 3, 4, 5], '09:00', '14:00', null, 'Parish office', null, null],
            ['Vespers & Benediction', 'adoration', 'weekly', [0], '17:00', null, null, null, null, null],
            ['End of the Month Adoration', 'adoration', 'monthly', [-1, 5], '19:00', null, null, null, null, null],
            ['Infant Baptism Class', 'catechism', 'monthly', [-1, 6], '10:00', null, null, 'Parish Office Complex', 'Parents & godparents', null],
            ['Holy Communion 1', 'catechism', 'weekly', [6], '09:00', null, $joseph, null, 'Children', null],
            ['Holy Communion 2', 'catechism', 'weekly', [6], '09:00', null, $joseph, null, 'Children', null],
            ['Confirmation', 'catechism', 'weekly', [6], '09:00', null, $joseph, null, 'Teens', null],
            ['Confirmation', 'catechism', 'weekly', [0], '13:30', null, null, null, 'Adults', null],
            ['RCIA', 'catechism', 'weekly', [0], '13:30', null, null, null, 'Adults', null],
            ['Parish Bible Study', 'bible_study', 'weekly', [2], '18:30', null, null, 'Parish Hall', null, 'https://zoom.us/j/0000000000'],
            ['Children & Youth Bible Study', 'bible_study', 'weekly', [6], '09:30', null, $trinity, null, 'Children & youth', null],
            ['Healing Service', 'healing', 'monthly', [3, 5], '19:00', null, null, null, null, null],
            ['Pre-Cana Marriage Course', 'marriage', 'monthly', [1, 6], '10:00', '13:00', null, 'Parish Hall', 'Engaged couples', null],
            ['Discipleship Training', 'formation', 'weekly', [1], '18:00', null, null, null, 'Youths', null],
            ['Discipleship Training', 'formation', 'weekly', [3], '18:00', null, null, null, 'Adults', null],
        ];

        foreach ($rows as $order => [$title, $group, $repeat, $days, $from, $until, $church, $venue, $audience, $online]) {
            ParishProgramme::query()->updateOrCreate(
                ['title' => $title, 'programme_group' => $group, 'audience' => $audience, 'outstation_id' => $church, 'start_time' => $from],
                [
                    'programme_repeat' => $repeat,
                    'weekdays' => $repeat === 'weekly' ? $days : null,
                    'month_week' => $repeat === 'monthly' ? $days[0] : null,
                    'month_weekday' => $repeat === 'monthly' ? $days[1] : null,
                    'end_time' => $until,
                    'venue' => $venue,
                    'online_url' => $online,
                    'flow_order' => $order,
                    'status' => true,
                ],
            );
        }
    }

    protected function join(Society $society, int $userId, ?int $by): void
    {
        SocietyMember::query()->updateOrCreate(
            ['society_id' => $society->id, 'user_id' => $userId],
            ['membership_status' => StatusMembership::ACTIVE, 'left_on' => null, 'joined_on' => $this->today()->subYears(2)->startOfMonth(), 'added_by' => $by],
        );
    }

    protected function seedRegistrations(): void
    {
        $joseph = Outstation::query()->where('slug', 'st-josephs-chapel')->value('id');
        $trinity = Outstation::query()->where('slug', 'holy-trinity-station')->value('id');

        $rows = [
            ['Uchenna Agu', 'uchenna.agu', '08035559001', $joseph, 'Moved here from another parish in January.'],
            ['Rita Nwankwo', 'rita.nwankwo', '08035559002', $joseph, null],
            ['Felix Obinna', null, '08035559003', $trinity, 'No email, please call.'],
            ['Juliet Ekwueme', 'juliet.ekwueme', null, null, 'New in the parish with my two children.'],
            ['Paul Ogbu', 'paul.ogbu', '08035559005', null, null],
        ];

        foreach ($rows as [$name, $handle, $phone, $outstationId, $note]) {
            $email = $handle ? $handle.'@'.self::DOMAIN : null;

            ParishRegistration::query()->updateOrCreate(['name' => $name], [
                'email' => $email,
                ...app(MemberService::class)->normalizePhone($phone),
                'phone_iso2' => $phone ? 'ng' : null,
                'outstation_id' => $outstationId,
                'zone_id' => $this->zone(random_int(1, 6))?->id,
                'note' => $note,
                'registration_status' => StatusRegistration::PENDING,
            ]);
        }
    }
}
