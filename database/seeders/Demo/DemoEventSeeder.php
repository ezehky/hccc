<?php

namespace Database\Seeders\Demo;

use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Models\MediaPost;
use App\Models\ParishEvent;
use App\Services\BlogService;
use App\Services\ParishEventService;
use Carbon\CarbonImmutable;

/**
 * The events calendar and the Activities page.
 *
 * Events go through ParishEventService::save(), which works out the indexed
 * start and end instants and stores the days that keep other hours, exactly as
 * the admin screen does. Matched on the title, so a second run moves the dates
 * forward to stay upcoming rather than adding a copy.
 *
 * Activities are the media team's write-ups of what has already happened, so
 * they are all dated in the past. They carry no photos: those come from the
 * image library, and the demo uploads nothing.
 */
class DemoEventSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $this->seedEvents();
        $this->seedActivities();
    }

    protected function seedEvents(): void
    {
        $service = app(ParishEventService::class);

        foreach ($this->events() as $event) {
            $days = $event['days'] ?? [];
            unset($event['days']);

            $model = ParishEvent::query()->firstOrNew(['title' => $event['title']]);
            $model->fill([
                ...$event,
                'starts_on' => $event['starts_on']->toDateString(),
                'ends_on' => $event['ends_on']->toDateString(),
                'status' => StatusDefault::ACTIVE,
            ]);

            $service->save($model, $days);
        }
    }

    protected function seedActivities(): void
    {
        $admin = $this->admin();
        $blog = app(BlogService::class);

        foreach ($this->activities() as $activity) {
            MediaPost::query()->updateOrCreate(
                ['slug' => $activity['slug']],
                [
                    ...$activity,
                    'description' => $blog->sanitize($activity['description']),
                    'user_id' => $admin?->id,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function events(): array
    {
        $today = $this->today();
        $sunday = $this->lastSunday();
        $parish = $this->parishName();

        $retreat = $today->next(CarbonImmutable::FRIDAY)->addWeek();

        return [
            [
                'title' => 'Parish retreat',
                'summary' => 'Three days of prayer, talks and confession for the whole parish.',
                'description' => '<p>Led by a visiting retreat master. Friday and Saturday hold in the evening; Sunday closes with Mass and adoration in the afternoon.</p>',
                'starts_on' => $retreat,
                'ends_on' => $retreat->addDays(2),
                'start_time' => '17:00',
                'end_time' => '20:00',
                'location' => 'Parish church',
                'event_status' => StatusActivity::SCHEDULED,
                'days' => [
                    ['event_date' => $retreat->addDays(2)->toDateString(), 'start_time' => '15:00', 'end_time' => '18:00', 'is_skipped' => false],
                ],
            ],
            [
                'title' => 'Youth week',
                'summary' => 'Talks, sports, a quiz and a youth Mass to close the week.',
                'description' => '<p>Organised by the Catholic Youth Organisation. Every young person of the parish is welcome, members or not.</p>',
                'starts_on' => $today->addWeeks(3)->startOfWeek(),
                'ends_on' => $today->addWeeks(3)->startOfWeek()->addDays(6),
                'start_time' => '16:00',
                'end_time' => '19:00',
                'location' => 'Parish hall',
                'society_id' => $this->society('cyon')?->id,
                'event_status' => StatusActivity::SCHEDULED,
            ],
            [
                'title' => 'Advent recollection',
                'summary' => 'A morning of reflection to prepare for Christmas.',
                'description' => '<p>Talks by the Parish Priest, the sacrament of Penance, and Mass at noon.</p>',
                'starts_on' => $sunday->addWeeks(4)->subDay(),
                'ends_on' => $sunday->addWeeks(4)->subDay(),
                'start_time' => '08:00',
                'end_time' => '13:00',
                'location' => 'Parish church',
                'event_status' => StatusActivity::SCHEDULED,
            ],
            [
                'title' => 'Carol night',
                'summary' => 'Nine lessons and carols by the parish choir and the societies.',
                'description' => "<p>An evening of carols and readings, with light refreshments after. Bring the family - and a friend who has not been to {$parish} before.</p>",
                'starts_on' => $sunday->addWeeks(5)->subDays(2),
                'ends_on' => $sunday->addWeeks(5)->subDays(2),
                'start_time' => '18:00',
                'end_time' => '21:00',
                'location' => 'Parish church',
                'society_id' => $this->society('choir')?->id,
                'event_status' => StatusActivity::SCHEDULED,
            ],
            [
                'title' => 'Couples\' seminar',
                'summary' => 'Marriage enrichment for couples of every age.',
                'description' => '<p>Postponed while a new date is agreed with the speakers. Couples who registered keep their place.</p>',
                'starts_on' => $today->addWeeks(6),
                'ends_on' => $today->addWeeks(6),
                'start_time' => '10:00',
                'end_time' => '14:00',
                'location' => 'Parish hall',
                'society_id' => $this->society('cfc')?->id,
                'event_status' => StatusActivity::POSTPONED,
            ],
            [
                'title' => 'Corpus Christi procession',
                'summary' => 'The Blessed Sacrament carried through the parish streets.',
                'description' => '<p>After the second Mass, with benediction at three altars prepared by the zones.</p>',
                'starts_on' => $sunday->subWeeks(10),
                'ends_on' => $sunday->subWeeks(10),
                'start_time' => '11:30',
                'end_time' => '14:00',
                'location' => 'From the parish church',
                'event_status' => StatusActivity::HELD,
            ],
            [
                'title' => 'Parish family day',
                'summary' => 'Games, food and fellowship for every family of the parish.',
                'description' => '<p>A day out on the parish field with a football match between the CMO and the CYON.</p>',
                'starts_on' => $sunday->subWeeks(14)->subDay(),
                'ends_on' => $sunday->subWeeks(14)->subDay(),
                'start_time' => '10:00',
                'end_time' => '17:00',
                'location' => 'Parish field',
                'event_status' => StatusActivity::HELD,
            ],
        ];
    }

    /**
     * @return array<int, array{title: string, slug: string, subject: string, held_on: mixed, description: string}>
     */
    protected function activities(): array
    {
        $sunday = $this->lastSunday();

        return [
            [
                'title' => 'Harvest launch',
                'slug' => 'harvest-launch-'.$this->today()->year,
                'subject' => 'Harvest',
                'held_on' => $sunday->subWeeks(5),
                'description' => '<p>The harvest committee was inaugurated after the second Mass and the season opened with a procession of the societies.</p>',
            ],
            [
                'title' => 'Corpus Christi procession',
                'slug' => 'corpus-christi-procession-'.$this->today()->year,
                'subject' => 'Procession',
                'held_on' => $sunday->subWeeks(10),
                'description' => '<p>Thousands walked behind the Blessed Sacrament through the parish, stopping for benediction at the three altars the zones prepared.</p>',
            ],
            [
                'title' => 'Youth retreat',
                'slug' => 'youth-retreat-'.$this->today()->year,
                'subject' => 'Youth Retreat',
                'held_on' => $sunday->subWeeks(7)->subDay(),
                'description' => '<p>Sixty young people spent the weekend in prayer, talks and sport, closing with a youth Mass.</p>',
            ],
            [
                'title' => 'Visit to the motherless babies home',
                'slug' => 'visit-to-the-motherless-babies-home-'.$this->today()->year,
                'subject' => 'Outreach',
                'held_on' => $sunday->subWeeks(3)->subDays(2),
                'description' => '<p>The Society of St. Vincent de Paul and the CWO took food, clothing and toiletries donated by parishioners.</p>',
            ],
            [
                'title' => 'Sunday Mass with the choir festival',
                'slug' => 'choir-festival-mass-'.$this->today()->year,
                'subject' => 'Sunday Mass',
                'held_on' => $sunday->subWeeks(2),
                'description' => '<p>The parish choir hosted the deanery choir festival at the second Mass.</p>',
            ],
        ];
    }
}
