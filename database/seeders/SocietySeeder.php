<?php

namespace Database\Seeders;

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusDefault;
use App\Models\Society;
use Illuminate\Database\Seeder;

/**
 * The pious societies, organisations and apostolates found in nearly every
 * Nigerian parish.
 *
 * Seeded unpublished, with a one-line summary and nothing else: meeting times,
 * contacts and the society's own description are the society's to give, and
 * a parish that has no Knights of St. John simply deletes the row.
 */
class SocietySeeder extends Seeder
{
    /**
     * @var array<int, array{0: string, 1: string, 2: SocietyGroupEnum, 3: string}>
     */
    protected const SOCIETIES = [
        ['Catholic Men Organisation', 'cmo', SocietyGroupEnum::SOCIETY, 'The organisation of Catholic men of the parish.'],
        ['Catholic Women Organisation', 'cwo', SocietyGroupEnum::SOCIETY, 'The organisation of Catholic women of the parish.'],
        ['Catholic Youth Organisation of Nigeria', 'cyon', SocietyGroupEnum::YOUTH, 'The parish youth, from confirmation to marriage or forty.'],
        ['Catholic Charismatic Renewal', 'ccr', SocietyGroupEnum::APOSTOLATE, 'Prayer, praise and the gifts of the Holy Spirit.'],
        ['Legion of Mary', 'legion-of-mary', SocietyGroupEnum::APOSTOLATE, 'Lay apostolate under the patronage of the Blessed Virgin.'],
        ['Society of St. Vincent de Paul', 'svdp', SocietyGroupEnum::SOCIETY, 'Personal service of the poor and the sick.'],
        ['Knights of St. Mulumba', 'ksm', SocietyGroupEnum::CONFRATERNITY, 'Catholic knighthood in honour of St. Matthias Mulumba.'],
        ['Ladies of St. Mulumba', 'lsm', SocietyGroupEnum::CONFRATERNITY, 'The ladies auxiliary of the Knights of St. Mulumba.'],
        ['Knights of St. John International', 'ksji', SocietyGroupEnum::CONFRATERNITY, 'Catholic knighthood of St. John the Baptist.'],
        ['Ladies Auxiliary of the Knights of St. John', 'la-ksji', SocietyGroupEnum::CONFRATERNITY, 'The ladies auxiliary of the Knights of St. John.'],
        ['Knights of St. Columbus', 'kofc', SocietyGroupEnum::CONFRATERNITY, 'Catholic fraternal service in charity, unity and fraternity.'],
        ['Confraternity of the Most Holy Rosary', 'holy-rosary', SocietyGroupEnum::CONFRATERNITY, 'Devotion to Our Lady through the Rosary.'],
        ['Confraternity of the Sacred Heart of Jesus', 'sacred-heart', SocietyGroupEnum::CONFRATERNITY, 'Devotion and reparation to the Sacred Heart.'],
        ['Blessed Sacrament Confraternity', 'blessed-sacrament', SocietyGroupEnum::CONFRATERNITY, 'Adoration of Jesus in the Blessed Sacrament.'],
        ['Divine Mercy Apostolate', 'divine-mercy', SocietyGroupEnum::APOSTOLATE, 'Spreading the message of the Divine Mercy.'],
        ['St. Anthony Guild', 'st-anthony', SocietyGroupEnum::SOCIETY, 'Prayer and charity under St. Anthony of Padua.'],
        ['St. Jude Society', 'st-jude', SocietyGroupEnum::SOCIETY, 'Devotion to St. Jude, patron of difficult cases.'],
        ['Christian Fathers Association', 'cfa', SocietyGroupEnum::SOCIETY, 'Catholic fathers in faith and family life.'],
        ['Christian Mothers Association', 'cma', SocietyGroupEnum::SOCIETY, 'Catholic mothers in faith and family life.'],
        ['Altar Servers', 'altar-servers', SocietyGroupEnum::MINISTRY, 'Serving at the altar during the liturgy.'],
        ['Lectors', 'lectors', SocietyGroupEnum::MINISTRY, 'Proclaiming the Word of God at Mass.'],
        ['Extraordinary Ministers of Holy Communion', 'emhc', SocietyGroupEnum::MINISTRY, 'Helping to distribute Holy Communion.'],
        ['Parish Choir', 'choir', SocietyGroupEnum::MINISTRY, 'Leading the parish in sung worship.'],
        ['Ushers and Wardens', 'wardens', SocietyGroupEnum::MINISTRY, 'Welcome, order and collection at the liturgy.'],
        ['Block Rosary Crusade', 'block-rosary', SocietyGroupEnum::YOUTH, 'Children praying the Rosary from home to home.'],
        ['Holy Childhood Association', 'holy-childhood', SocietyGroupEnum::YOUTH, 'Children helping children through prayer and giving.'],
        ['Catholic Students Association', 'cathsan', SocietyGroupEnum::YOUTH, 'Catholic students in secondary and higher institutions.'],
        ['Young Catholic Students', 'ycs', SocietyGroupEnum::YOUTH, 'Catholic students living their faith at school.'],
        ['St. Theresa Society of the Child Jesus', 'st-theresa', SocietyGroupEnum::SOCIETY, 'The little way of St. Thérèse of Lisieux.'],
        ['Couples for Christ', 'cfc', SocietyGroupEnum::APOSTOLATE, 'Renewing and strengthening Christian families.'],
    ];

    public function run(): void
    {
        foreach (self::SOCIETIES as $order => [$name, $slug, $group, $summary]) {
            Society::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'slug' => $slug,
                    'society_group' => $group,
                    'summary' => $summary,
                    'flow_order' => $order + 1,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }
}
