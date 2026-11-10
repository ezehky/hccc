<?php

namespace Database\Seeders\Demo;

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Enums\StatusDefault;
use App\Models\Clergy;

/**
 * The clergy page, current and past.
 *
 * The two popes are the real ones. Everybody else - the archbishop, the
 * auxiliary, the parish priests and their assistants - is invented, and none
 * of them has an account, so each is entered by name the way a priest of the
 * parish's past is. Matched on the name.
 */
class DemoClergySeeder extends DemoContentSeeder
{
    public function run(): void
    {
        foreach ($this->clergy() as $order => $clergy) {
            Clergy::query()->updateOrCreate(
                ['full_name' => $clergy['full_name']],
                [
                    ...$clergy,
                    'flow_order' => $order + 1,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function clergy(): array
    {
        $parish = $this->parishName();

        return [
            [
                'full_name' => 'Leo XIV',
                'title' => 'His Holiness Pope',
                'position' => 'Supreme Pontiff',
                'clergy_rank' => ClergyRankEnum::POPE,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2025',
                'bio' => 'Robert Francis Prevost, elected Bishop of Rome on 8 May 2025.',
            ],
            [
                'full_name' => 'Francis',
                'title' => 'Pope',
                'position' => 'Supreme Pontiff',
                'clergy_rank' => ClergyRankEnum::POPE,
                'clergy_group' => ClergyGroupEnum::PAST,
                'tenure_start' => '2013',
                'tenure_end' => '2025',
                'bio' => 'Jorge Mario Bergoglio, the first pope from the Americas.',
            ],
            [
                'full_name' => 'Emmanuel Adebayo',
                'title' => 'Most Rev.',
                'position' => 'Metropolitan Archbishop',
                'clergy_rank' => ClergyRankEnum::ARCHBISHOP,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2019',
                'bio' => 'Shepherd of the archdiocese since 2019, and before that its auxiliary bishop for six years.',
            ],
            [
                'full_name' => 'Peter Onyekachi',
                'title' => 'Most Rev.',
                'position' => 'Auxiliary Bishop',
                'clergy_rank' => ClergyRankEnum::BISHOP,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2021',
                'bio' => 'Auxiliary bishop with responsibility for the deanery, and a regular visitor for confirmations.',
            ],
            [
                'full_name' => 'Anthony Chukwuemeka Obi',
                'title' => 'Very Rev. Fr.',
                'position' => 'Parish Priest',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2022',
                'bio' => "Ordained in 2004, Fr. Anthony served as a seminary formator and a hospital chaplain before he was sent to {$parish} as Parish Priest in 2022. He has a particular love for the youth apostolate and for the parish's work with the sick.",
            ],
            [
                'full_name' => 'Paul Adewale',
                'title' => 'Rev. Fr.',
                'position' => 'Assistant Parish Priest',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2024',
                'bio' => 'Ordained in 2019. Fr. Paul looks after the Catholic Youth Organisation, the altar servers and the catechism classes.',
            ],
            [
                'full_name' => 'Martin Eze',
                'title' => 'Rev. Deacon',
                'position' => 'Deacon on pastoral year',
                'clergy_rank' => ClergyRankEnum::OTHER,
                'clergy_group' => ClergyGroupEnum::CURRENT,
                'tenure_start' => '2026',
                'bio' => 'Deacon Martin is with the parish for his pastoral year before priestly ordination.',
            ],
            [
                'full_name' => 'Gregory Nwankwo',
                'title' => 'Rev. Fr.',
                'position' => 'Parish Priest',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::PAST,
                'tenure_start' => '2015',
                'tenure_end' => '2022',
                'bio' => 'Fr. Gregory saw the parish hall built and the zones reorganised into the fourteen the parish keeps today.',
            ],
            [
                'full_name' => 'Cyprian Ojo',
                'title' => 'Rev. Fr.',
                'position' => 'Assistant Parish Priest',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::PAST,
                'tenure_start' => '2019',
                'tenure_end' => '2023',
                'bio' => 'Remembered for the Saturday youth catechesis he began, which still runs.',
            ],
            [
                'full_name' => 'Bernard Okafor',
                'title' => 'Rev. Fr.',
                'position' => 'Parish Priest',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::PAST,
                'tenure_start' => '2008',
                'tenure_end' => '2015',
                'bio' => 'The first Parish Priest once the community was erected a parish. He completed and dedicated the church.',
            ],
            [
                'full_name' => 'Augustine Mba',
                'title' => 'Rev. Fr.',
                'position' => 'Priest in charge',
                'clergy_rank' => ClergyRankEnum::PRIEST,
                'clergy_group' => ClergyGroupEnum::PAST,
                'tenure_start' => '1998',
                'tenure_end' => '2008',
                'bio' => 'Gathered the first families for Mass in a school classroom, and laid the foundation stone of the church.',
            ],
        ];
    }
}
