<?php

namespace Database\Seeders\Demo;

use App\Enums\OfficeHourGroupEnum;
use App\Enums\StatusDefault;
use App\Models\HistoryMilestone;
use App\Models\OfficeHour;
use App\Services\BlogService;
use App\Services\SiteConfigurationService;

/**
 * The Parish page and the Parish history timeline.
 *
 * The about copy fills only the parish settings still blank, so a demo run on
 * a copy where somebody typed the real mission never overwrites it. Nothing
 * here names a place: the archdiocese and the directions stay empty, and the
 * copy quotes the site's own name.
 */
class DemoParishSeeder extends DemoContentSeeder
{
    /**
     * Stored as sanitised rich text, as the settings screen stores them.
     */
    protected const RICH_KEYS = ['mission', 'office_services', 'catechist_note', 'sick_call'];

    public function run(): void
    {
        $this->seedAbout();
        $this->seedHistory();
        $this->seedOfficeHours();
    }

    protected function seedOfficeHours(): void
    {
        // Weekday 0 is Sunday.
        $hours = [
            OfficeHourGroupEnum::CATECHIST_OFFICE->value => [[0, '08:00', '12:00'], [1, '09:00', '16:00'], [2, '09:00', '16:00'], [3, '09:00', '16:00'], [4, '09:00', '16:00'], [5, '09:00', '16:00'], [6, '09:00', '13:00']],
            OfficeHourGroupEnum::PARISH_OFFICE->value => [[2, '09:00', '17:00'], [3, '09:00', '17:00'], [4, '09:00', '17:00'], [5, '09:00', '17:00'], [6, '10:00', '14:00']],
        ];

        foreach ($hours as $group => $days) {
            foreach ($days as [$weekday, $opens, $closes]) {
                OfficeHour::query()->updateOrCreate(
                    ['office_hour_group' => $group, 'office_service_id' => null, 'weekday' => $weekday],
                    ['opens_at' => $opens, 'closes_at' => $closes],
                );
            }
        }
    }

    protected function seedAbout(): void
    {
        $service = app(SiteConfigurationService::class);
        $config = (array) ($service->getConfigs(raw: true) ?: []);
        $parish = $service->group('parish');
        $blog = app(BlogService::class);

        foreach ($this->about() as $key => $value) {
            if (filled($parish[$key] ?? null)) {
                continue;
            }

            $parish[$key] = \in_array($key, self::RICH_KEYS, true) ? $blog->sanitize($value) : $value;
        }

        $config['parish'] = $parish;

        $service->update($config);
    }

    protected function seedHistory(): void
    {
        foreach ($this->milestones() as $order => $milestone) {
            HistoryMilestone::query()->updateOrCreate(
                ['title' => $milestone['title']],
                [
                    ...$milestone,
                    'flow_order' => $order + 1,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }

    /**
     * @return array<string, string>
     */
    protected function about(): array
    {
        $parish = $this->parishName();

        return [
            'tagline' => 'A family of faith, hope and charity',
            'about_intro' => "{$parish} is a Catholic parish community of some fourteen zones and thirty societies, gathered around the altar every Sunday and sent out every week to serve.",
            'mission' => '<p>To know, love and serve God as one family: by worthy celebration of the sacraments, faithful teaching of the Catholic faith, care for the poor and the sick, and the formation of our young people as missionary disciples.</p><ul><li>Worship that is reverent and joyful</li><li>Catechesis for every age</li><li>Charity that reaches every zone</li></ul>',
            'office_services' => '<p>The parish office registers new parishioners, books Masses, receives requests for baptism and marriage, issues baptismal certificates and letters of recommendation, and arranges appointments with the priests.</p>',
            'catechist_note' => '<p>The catechist prepares children and adults for First Holy Communion, Confirmation and reception into the Church. Classes hold on Saturdays after the morning Mass.</p>',
            'sick_call' => '<p>For a sick call at any hour, ring the parish emergency line. Please give the name of the sick person, the address and the nearest landmark. During the day the priest on duty can also be reached through the parish office.</p>',
        ];
    }

    /**
     * @return array<int, array{year: int, month: ?int, day: ?int, title: string, body: string}>
     */
    protected function milestones(): array
    {
        $parish = $this->parishName();

        return [
            ['year' => 1996, 'month' => 3, 'day' => null, 'title' => 'The first Mass', 'body' => 'Eleven families gather for Sunday Mass in a primary school classroom, with a visiting priest from the mother parish.'],
            ['year' => 1998, 'month' => 9, 'day' => 14, 'title' => 'A priest in charge', 'body' => 'The community becomes an outstation with its own priest in charge, and the first societies - the CMO, the CWO and the Legion of Mary - are formed.'],
            ['year' => 2003, 'month' => 5, 'day' => 3, 'title' => 'The foundation stone is laid', 'body' => 'The archbishop blesses the land and lays the foundation stone of the permanent church.'],
            ['year' => 2008, 'month' => 11, 'day' => 23, 'title' => "{$parish} is erected a parish", 'body' => 'On the Solemnity of Christ the King the outstation is erected a parish and receives its first Parish Priest.'],
            ['year' => 2011, 'month' => 9, 'day' => 14, 'title' => 'The church is dedicated', 'body' => 'The completed church is consecrated, with a thousand parishioners filling the nave and the grounds.'],
            ['year' => 2016, 'month' => null, 'day' => null, 'title' => 'The parish hall opens', 'body' => 'Funded by three harvests and the generosity of the zones, the parish hall gives the societies, the catechism classes and the youth a home.'],
            ['year' => 2021, 'month' => 9, 'day' => 14, 'title' => 'Silver jubilee', 'body' => 'Twenty-five years since the first Mass, marked with a jubilee Mass, a parish history book and a scholarship fund for children of the parish.'],
            ['year' => 2025, 'month' => null, 'day' => null, 'title' => 'The Jubilee Year of Hope', 'body' => 'Pilgrims of the parish walk to the archdiocesan jubilee church, and the parish begins its outreach to the prisons and the elderly.'],
        ];
    }
}
