<?php

namespace Database\Seeders\Demo;

use App\Enums\StatusDefault;
use App\Models\KnighthoodBann;
use App\Models\MarriageBann;
use App\Models\Vacancy;
use App\Services\BlogService;

/**
 * The banns page - marriages and knighthood investitures - and the vacancies.
 *
 * Every bann is windowed from a week ago to a fortnight ahead, so all of them
 * are being published whenever the demo is seeded. Two knighthood candidates
 * are demo members and are read from their accounts; the third is typed, the
 * way a candidate from another parish is.
 */
class DemoBannsSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $admin = $this->admin();
        $from = $this->today()->subWeek();
        $until = $this->today()->addWeeks(2);

        foreach ($this->marriages() as [$slug, $groom, $groomParish, $bride, $brideParish]) {
            MarriageBann::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'groom_name' => $groom,
                    'groom_parish' => $groomParish,
                    'bride_name' => $bride,
                    'bride_parish' => $brideParish,
                    'publish_from' => $from,
                    'publish_until' => $until,
                    'rounds' => 3,
                    'approved_by' => $admin?->id,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }

        foreach ($this->knighthoods() as $bann) {
            $user = isset($bann['member']) ? $this->member($bann['member']) : null;

            KnighthoodBann::query()->updateOrCreate(
                ['slug' => $bann['slug']],
                [
                    'user_id' => $user?->id,
                    'candidate_name' => $user ? null : $bann['candidate_name'],
                    'candidate_parish' => $bann['candidate_parish'] ?? null,
                    'society_id' => $this->society($bann['order'])?->id,
                    'knighthood_rank' => $bann['rank'],
                    'investiture_on' => $this->lastSunday()->addWeeks(4),
                    'publish_from' => $from,
                    'publish_until' => $until,
                    'rounds' => 3,
                    'approved_by' => $admin?->id,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }

        $blog = app(BlogService::class);

        foreach ($this->vacancies() as $vacancy) {
            Vacancy::query()->updateOrCreate(
                ['slug' => $vacancy['slug']],
                [
                    ...$vacancy,
                    'content' => $blog->sanitize($vacancy['content']),
                    'how_to_apply' => $blog->sanitize($vacancy['how_to_apply']),
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }

    /**
     * Slug, groom, groom's parish, bride, bride's parish. A null parish is this one.
     *
     * @return array<int, array{0: string, 1: string, 2: ?string, 3: string, 4: ?string}>
     */
    protected function marriages(): array
    {
        return [
            ['demo-obinna-and-chiamaka', 'Obinna Kalu', null, 'Chiamaka Eze', null],
            ['demo-femi-and-jumoke', 'Femi Oladipo', 'St. Patrick\'s Parish', 'Jumoke Adekunle', null],
            ['demo-uchenna-and-ifeoma', 'Uchenna Agu', null, 'Ifeoma Nwachukwu', 'St. Theresa\'s Parish'],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    protected function knighthoods(): array
    {
        return [
            ['slug' => 'demo-ksm-michael-udeh', 'member' => 'michael.udeh', 'order' => 'ksm', 'rank' => 'Knight'],
            ['slug' => 'demo-lsm-adaeze-nnamdi', 'member' => 'adaeze.nnamdi', 'order' => 'lsm', 'rank' => 'Lady'],
            ['slug' => 'demo-ksji-francis-okeke', 'candidate_name' => 'Francis Okeke', 'candidate_parish' => 'St. Joseph\'s Parish', 'order' => 'ksji', 'rank' => 'Knight'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function vacancies(): array
    {
        $parish = $this->parishName();

        return [
            [
                'title' => 'Parish secretary',
                'slug' => 'parish-secretary',
                'summary' => 'Full-time, to run the parish office with the priests.',
                'content' => "<p>{$parish} is looking for a parish secretary to manage the parish register, Mass bookings, correspondence and the office diary.</p><ul><li>A first degree or HND</li><li>Good computer and record-keeping skills</li><li>A practising Catholic</li></ul>",
                'how_to_apply' => '<p>Send a CV and a letter of recommendation from your parish priest to the parish office.</p>',
                'closes_on' => $this->today()->addWeeks(3),
            ],
            [
                'title' => 'Organist',
                'slug' => 'organist',
                'summary' => 'Part-time, for the Sunday Masses and choir rehearsals.',
                'content' => '<p>To accompany the Sunday Masses, feast days and the weekly choir rehearsal. Experience with the Catholic liturgy is required.</p>',
                'how_to_apply' => '<p>Apply to the choir master through the parish office. Shortlisted applicants will be asked to play at an audition.</p>',
                'closes_on' => $this->today()->addWeeks(5),
            ],
            [
                'title' => 'Security guard',
                'slug' => 'security-guard',
                'summary' => 'Night shifts on the parish grounds.',
                'content' => '<p>To guard the church, the hall and the presbytery overnight. Previous security experience is an advantage.</p>',
                'how_to_apply' => '<p>Collect a form from the parish office and return it with a guarantor\'s letter.</p>',
                'closes_on' => $this->today()->addWeeks(2),
            ],
        ];
    }
}
