<?php

namespace Database\Seeders;

use App\Enums\SacramentEnum;
use App\Enums\StatusDefault;
use App\Models\Sacrament;
use Illuminate\Database\Seeder;

/**
 * A row for every sacrament, with the requirements most Nigerian parishes ask
 * for as a starting draft.
 *
 * Unpublished, always: the parish office reads each one against what this
 * parish actually asks for, corrects it, and only then publishes it. A row the
 * office has already written is never overwritten by a re-seed.
 */
class SacramentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SacramentEnum::cases() as $sacrament) {
            $draft = $this->draft($sacrament);

            $row = Sacrament::query()->firstOrNew(['sacrament' => $sacrament]);

            if ($row->exists && (filled($row->requirements) || filled($row->preparation))) {
                continue;
            }

            $row->fill([
                'summary' => $row->summary ?: $draft['summary'],
                'requirements' => $draft['requirements'],
                'preparation' => $draft['preparation'],
                'status' => $row->status ?? StatusDefault::INACTIVE,
            ]);
            $row->save();
        }
    }

    /**
     * @return array{summary: string, requirements: string, preparation: string}
     */
    protected function draft(SacramentEnum $sacrament): array
    {
        return match ($sacrament) {
            SacramentEnum::BAPTISM => [
                'summary' => 'The first sacrament of initiation, by which we are born again as children of God.',
                'requirements' => <<<'MD'
                - A completed baptism form from the parish office
                - The child's birth certificate (or a hospital birth record)
                - The parents' church marriage certificate, where the parents are married
                - Godparents who are confirmed, practising Catholics, at least 16 years old
                - A godparent from another parish brings a letter from their parish priest
                - Adults (catechumens) complete the catechumenate before baptism
                MD,
                'preparation' => <<<'MD'
                - Parents and godparents attend the baptism class in the weeks before
                - Register at least two weeks before the baptism date
                - Baptisms are celebrated on the dates the parish announces
                MD,
            ],
            SacramentEnum::FIRST_HOLY_COMMUNION => [
                'summary' => 'Receiving the Body and Blood of Christ for the first time.',
                'requirements' => <<<'MD'
                - A baptism certificate (from the parish of baptism, if not here)
                - The child is of the age the parish sets, usually seven years or older
                - Regular attendance at catechism classes
                MD,
                'preparation' => <<<'MD'
                - Catechism classes for the period the catechist announces
                - First Confession before First Holy Communion
                - A parents' meeting before the celebration
                MD,
            ],
            SacramentEnum::CONFIRMATION => [
                'summary' => 'Sealed with the gift of the Holy Spirit to bear witness to Christ.',
                'requirements' => <<<'MD'
                - Baptism and First Holy Communion certificates
                - A sponsor who is a confirmed, practising Catholic (not a parent)
                - A confirmation name - the name of a saint
                - Completion of the confirmation catechism classes
                MD,
                'preparation' => <<<'MD'
                - Confirmation classes for the period the catechist announces
                - A retreat and confession before the day
                - Confirmation is administered by the Archbishop or his delegate on the date announced
                MD,
            ],
            SacramentEnum::MATRIMONY => [
                'summary' => 'A man and a woman joined by God in a lifelong covenant of love.',
                'requirements' => <<<'MD'
                - Notice to the parish priest at least three to six months before the wedding
                - Baptism and confirmation certificates of both parties, recently issued
                - A letter of freedom to marry (*status animarum*) from each party's parish
                - Completion of the marriage course
                - Publication of the banns on three Sundays
                - A mixed marriage needs the dispensation the parish priest will explain
                MD,
                'preparation' => <<<'MD'
                - The marriage preparation course with the parish counsellors
                - An interview with the parish priest
                - The banns are read in the parishes of both parties
                - Confession before the wedding
                MD,
            ],
            SacramentEnum::RECONCILIATION => [
                'summary' => 'The mercy of God and forgiveness of sins through the ministry of the priest.',
                'requirements' => <<<'MD'
                - An examination of conscience before coming
                - Confession is heard at the times on the Mass & Liturgy page, or by appointment
                MD,
                'preparation' => <<<'MD'
                - Children prepare for First Confession in catechism class
                - Penitential services are held in Advent and Lent
                MD,
            ],
            SacramentEnum::ANOINTING => [
                'summary' => 'Strength, peace and healing for the seriously ill, the elderly and the dying.',
                'requirements' => <<<'MD'
                - Call the parish office or the priest on duty; give the name, address and condition of the sick person
                - In an emergency, call at any hour
                MD,
                'preparation' => <<<'MD'
                - Prepare a table with a crucifix, a candle, water and a clean cloth
                - Where possible, the sick person makes their confession and receives Holy Communion
                MD,
            ],
            SacramentEnum::HOLY_ORDERS => [
                'summary' => 'The call to serve the Church as a deacon, priest or bishop.',
                'requirements' => <<<'MD'
                - Speak with the parish priest about a vocation
                - Baptism and confirmation certificates
                - Recommendation from the parish priest to the diocesan vocations director
                MD,
                'preparation' => <<<'MD'
                - Discernment with the vocations director and the parish priest
                - Entrance examination and interview for the seminary
                - Years of formation in the seminary
                MD,
            ],
        };
    }
}
