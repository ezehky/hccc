<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * What a parishioner chooses to show on the public Find Me page, beyond their
 * name. Each is a separate tick: somebody may want to be found by their
 * society office without publishing a phone number.
 */
enum DirectoryShareEnum: string
{
    use WithEnumHelpers;

    case PHOTO = 'photo';

    case POSITIONS = 'positions';

    case SOCIETIES = 'societies';

    case ZONE = 'zone';

    case PHONE = 'phone';

    case EMAIL = 'email';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PHOTO => 'Profile photo',
            self::POSITIONS => 'Posts and offices',
            self::SOCIETIES => 'Societies',
            self::ZONE => 'Zone',
            self::PHONE => 'Phone number',
            self::EMAIL => 'Email address',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function description(): string
    {
        return match ($this) {
            self::PHOTO => 'The photo on your profile.',
            self::POSITIONS => 'Offices you hold now - in a society, on the harvest committee, among the clergy.',
            self::SOCIETIES => 'The societies you belong to.',
            self::ZONE => 'The zone you are registered in.',
            self::PHONE => 'Anyone visiting the site can see and call it.',
            self::EMAIL => 'Anyone visiting the site can see and write to it.',
        };
    }

    /**
     * What a first-time listing starts with ticked: who you are and what you do,
     * never a way to reach you until you choose it.
     *
     * @return array<int, string>
     */
    public static function defaults(): array
    {
        return [self::PHOTO->value, self::POSITIONS->value, self::SOCIETIES->value];
    }
}
