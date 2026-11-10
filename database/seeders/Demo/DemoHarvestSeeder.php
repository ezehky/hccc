<?php

namespace Database\Seeders\Demo;

use App\Enums\HarvestCommitteeRoleEnum;
use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Models\HarvestActivity;
use App\Models\HarvestCommitteeMember;
use App\Models\HarvestYear;
use App\Models\LevyAssessment;
use App\Services\HarvestService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Two harvests: this year's, part way through its Sundays with the bazaar and
 * the final day still to come, and last year's, closed.
 *
 * This year's season is worked out from today - it opened five Sundays ago and
 * ends three Sundays from now - so the public page always shows some Sundays
 * held and some ahead. The levies are assessed but nothing is paid against
 * them: payments go through the ledger, and no demo money is invented there.
 */
class DemoHarvestSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $sunday = $this->lastSunday();

        $current = $this->seedYear(
            year: $this->today()->year,
            startsOn: $sunday->subWeeks(5),
            endsOn: $sunday->addWeeks(3),
            stage: HarvestStageEnum::PROGRAMME,
            theme: 'Give thanks to the Lord, for He is good',
        );

        $past = $this->seedYear(
            year: $this->today()->year - 1,
            startsOn: $sunday->subYear()->subWeeks(5)->startOfWeek(CarbonImmutable::SUNDAY),
            endsOn: $sunday->subYear()->addWeeks(3)->startOfWeek(CarbonImmutable::SUNDAY),
            stage: HarvestStageEnum::CLOSED,
            theme: 'The Lord has done great things for us',
        );

        app(HarvestService::class)->makeCurrent($current);

        $this->seedCommittee($current);
        $this->seedCommittee($past);
        $this->seedLevies($current);
        $this->seedLevies($past);
    }

    protected function seedYear(int $year, CarbonImmutable $startsOn, CarbonImmutable $endsOn, HarvestStageEnum $stage, string $theme): HarvestYear
    {
        $parish = $this->parishName();

        $harvest = HarvestYear::query()->updateOrCreate(
            ['year' => $year],
            [
                'theme' => $theme,
                'intro' => "Every year {$parish} gives thanks for the year's blessings with a season of Harvest Sundays, each one led by a society or a zone, ending in the bazaar and the Thanksgiving Mass on the final day.",
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'harvest_stage' => $stage,
                'levy_guidance' => 'Each society and zone is assessed a levy towards the harvest. Pay through the Give page under Harvest levy, choosing your society or zone, or at the parish office. Personal thanksgiving offerings are separate and welcome on any Harvest Sunday.',
                'show_progress' => false,
                'allow_late_settlement' => $stage === HarvestStageEnum::CLOSED,
                'status' => StatusDefault::ACTIVE,
            ],
        );

        $this->seedActivities($harvest, $startsOn, $endsOn);

        return $harvest;
    }

    /**
     * The launch, one Sunday for each society or zone in turn, the children's
     * harvest, the bazaar on the Saturday before the end, and the final day.
     */
    protected function seedActivities(HarvestYear $harvest, CarbonImmutable $startsOn, CarbonImmutable $endsOn): void
    {
        $hosts = [['society', 'cmo'], ['society', 'cwo'], ['zone', 1], ['society', 'cyon'], ['zone', 2], ['society', 'ccr'], ['zone', 3], ['society', 'legion-of-mary']];

        $activities = [[
            'title' => 'Harvest launch and committee inauguration',
            'slug' => 'harvest-launch',
            'activity_date' => $startsOn,
            'start_time' => '10:30',
            'harvest_stage' => HarvestStageEnum::COMMITTEE,
            'location' => 'Parish church, after the second Mass',
            'description' => 'The Parish Priest blesses the harvest committee and opens the season.',
        ]];

        $sundays = collect(CarbonPeriod::create($startsOn->addWeek(), '1 week', $endsOn->subWeek()))
            ->map(fn ($date) => CarbonImmutable::instance($date))
            ->values();

        foreach ($sundays as $number => $date) {
            [$kind, $key] = $hosts[$number % \count($hosts)];
            $society = $kind === 'society' ? $this->society($key) : null;
            $zone = $kind === 'zone' ? $this->zone($key) : null;

            $activities[] = [
                'title' => 'Harvest Sunday '.($number + 1).' - '.($society?->name ?? $zone?->name),
                'slug' => 'harvest-sunday-'.($number + 1),
                'activity_date' => $date,
                'start_time' => '09:00',
                'harvest_stage' => HarvestStageEnum::PROGRAMME,
                'location' => 'Parish church',
                'description' => 'The thanksgiving procession at the offertory is led this Sunday by '.($society?->name ?? $zone?->name).'.',
                'society_id' => $society?->id,
                'zone_id' => $zone?->id,
            ];
        }

        $activities[] = [
            'title' => 'Children\'s harvest',
            'slug' => 'childrens-harvest',
            'activity_date' => $endsOn->subWeek()->subDay(),
            'start_time' => '10:00',
            'harvest_stage' => HarvestStageEnum::PROGRAMME,
            'location' => 'Parish hall',
            'description' => 'The Holy Childhood Association and the Block Rosary children bring their own thanksgiving, with songs, a drama and refreshments.',
            'society_id' => $this->society('holy-childhood')?->id,
        ];

        $activities[] = [
            'title' => 'Harvest bazaar and fun fair',
            'slug' => 'harvest-bazaar',
            'activity_date' => $endsOn->subDay(),
            'start_time' => '11:00',
            'harvest_stage' => HarvestStageEnum::FINAL_DAY,
            'location' => 'Parish field',
            'description' => 'Stalls run by every society and zone: farm produce, food, clothing and crafts, a children\'s corner, and the auction of donated items. All proceeds go to the parish projects.',
        ];

        $activities[] = [
            'title' => 'Final day: Thanksgiving Mass and auction',
            'slug' => 'harvest-final-day',
            'activity_date' => $endsOn,
            'start_time' => '10:00',
            'harvest_stage' => HarvestStageEnum::FINAL_DAY,
            'location' => 'Parish church and grounds',
            'description' => 'One combined Thanksgiving Mass for the whole parish, followed by the presentation of the society and zone levies and the auction of the harvest gifts.',
        ];

        foreach ($activities as $order => $activity) {
            HarvestActivity::query()->updateOrCreate(
                ['harvest_year_id' => $harvest->id, 'slug' => $activity['slug']],
                [
                    ...$activity,
                    'flow_order' => $order + 1,
                    'activity_status' => $activity['activity_date']->isPast() ? StatusActivity::HELD : StatusActivity::SCHEDULED,
                ],
            );
        }
    }

    protected function seedCommittee(HarvestYear $harvest): void
    {
        $admin = $this->admin();

        $committee = [
            ['emeka.nwosu', HarvestCommitteeRoleEnum::CHAIRMAN],
            ['ngozi.okafor', HarvestCommitteeRoleEnum::VICE_CHAIRMAN],
            ['tobi.fashola', HarvestCommitteeRoleEnum::SECRETARY],
            ['grace.etim', HarvestCommitteeRoleEnum::FINANCIAL_SECRETARY],
            ['blessing.akpan', HarvestCommitteeRoleEnum::TREASURER],
            ['kelechi.anyanwu', HarvestCommitteeRoleEnum::PRO],
            ['tunde.bakare', HarvestCommitteeRoleEnum::MEMBER],
            ['patience.uche', HarvestCommitteeRoleEnum::MEMBER],
        ];

        foreach ($committee as $order => [$handle, $role]) {
            if (! $user = $this->member($handle)) {
                continue;
            }

            HarvestCommitteeMember::query()->updateOrCreate(
                ['harvest_year_id' => $harvest->id, 'user_id' => $user->id],
                [
                    'committee_role' => $role,
                    'flow_order' => $order + 1,
                    'status' => StatusDefault::ACTIVE,
                    'added_by' => $admin?->id,
                ],
            );
        }
    }

    protected function seedLevies(HarvestYear $harvest): void
    {
        $dueOn = $harvest->ends_on?->copy()->subWeek();

        $subjects = [
            [$this->society('cmo'), 500000],
            [$this->society('cwo'), 500000],
            [$this->society('cyon'), 150000],
            [$this->society('ksm'), 300000],
            [$this->society('ccr'), 200000],
            [$this->society('legion-of-mary'), 100000],
        ];

        foreach (range(1, 6) as $number) {
            $subjects[] = [$this->zone($number), 250000];
        }

        foreach ($subjects as [$subject, $amount]) {
            if (! $subject) {
                continue;
            }

            LevyAssessment::query()->updateOrCreate(
                [
                    'harvest_year_id' => $harvest->id,
                    'assessable_type' => $subject->getMorphClass(),
                    'assessable_id' => $subject->id,
                ],
                [
                    'amount' => $amount,
                    'currency' => 'NGN',
                    'due_on' => $dueOn,
                ],
            );
        }
    }
}
