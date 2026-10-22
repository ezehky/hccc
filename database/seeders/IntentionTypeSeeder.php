<?php

namespace Database\Seeders;

use App\Enums\MassPricingEnum;
use App\Enums\StatusDefault;
use App\Models\IntentionType;
use Illuminate\Database\Seeder;

/**
 * The Mass intentions a Nigerian parish is asked for week in, week out.
 *
 * Every type is seeded as a voluntary offering with no minimum: what a Mass
 * costs is the parish's decision, so nothing here assumes an amount. Set a rate
 * or a fixed amount on the type once the parish has agreed one, and delete any
 * the parish does not take.
 */
class IntentionTypeSeeder extends Seeder
{
    /**
     * @var array<int, array{0: string, 1: string, 2: string}>
     */
    protected const TYPES = [
        ['Thanksgiving', 'thanksgiving', 'Give the reason for thanksgiving, e.g. "For God\'s mercies on the Okafor family".'],
        ['Repose of the Soul', 'repose-of-the-soul', 'Give the full name of the departed, e.g. "For the repose of the soul of Late Mr. John Okafor".'],
        ['Special Intention', 'special-intention', 'The intention may be kept private: "For the special intention of Mrs. Grace Eze".'],
        ['Birthday', 'birthday', 'Give the name of the celebrant and, if you like, the age being marked.'],
        ['Wedding Anniversary', 'wedding-anniversary', 'Give the names of the couple and the anniversary being marked.'],
        ['Death Anniversary', 'death-anniversary', 'Give the full name of the departed and the anniversary being marked.'],
        ['Healing of the Sick', 'healing-of-the-sick', 'Give the name of the person who is ill.'],
        ['Journey Mercies', 'journey-mercies', 'Give the name of the traveller.'],
        ['Success in Examinations', 'success-in-examinations', 'Give the name of the student and the examination.'],
        ['Fruit of the Womb', 'fruit-of-the-womb', 'Give the names of the couple.'],
        ['Divine Protection', 'divine-protection', 'Give the name of the person or family.'],
        ['Holy Souls in Purgatory', 'holy-souls', 'For all the faithful departed, or for the departed of a family.'],
    ];

    public function run(): void
    {
        foreach (self::TYPES as $order => [$name, $slug, $guidance]) {
            IntentionType::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'guidance' => $guidance,
                    'pricing_mode' => MassPricingEnum::VOLUNTARY,
                    'amount' => 0,
                    'currency' => config('parish.currency', 'NGN'),
                    'requires_approval' => false,
                    'flow_order' => $order + 1,
                    'status' => StatusDefault::ACTIVE,
                ],
            );
        }
    }
}
