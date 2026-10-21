<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Where a person stands in one society.
 *
 * Membership is never deleted to record a change of standing: a retired,
 * banned or departed member stays on the roster as such, so the society's
 * history - and who led it - still names them.
 */
enum StatusMembership: int
{
    use WithEnumHelpers;

    case ACTIVE = 1;

    /** Temporarily barred from the society's activities, by its leaders. */
    case SUSPENDED = 2;

    case BANNED = 3;

    /** Stepped back after long service; still honoured as a member. */
    case RETIRED = 4;

    /** Sent forth from the parish - a seminarian to formation, a member on mission. */
    case SENT_FORTH = 5;

    /**
     * No longer a member, usually because they have moved on to the society
     * their age or state of life now belongs to - CYON to CMO or CWO.
     */
    case NON_MEMBER = 6;

    public function isActive(): bool
    {
        return $this === self::ACTIVE;
    }

    public function isSuspended(): bool
    {
        return $this === self::SUSPENDED;
    }

    public function isBanned(): bool
    {
        return $this === self::BANNED;
    }

    public function isRetired(): bool
    {
        return $this === self::RETIRED;
    }

    public function isSentForth(): bool
    {
        return $this === self::SENT_FORTH;
    }

    public function isNonMember(): bool
    {
        return $this === self::NON_MEMBER;
    }

    /**
     * Still counted on the society's roll. A suspension is a pause, not a
     * departure; everything else after ACTIVE has left the active roll.
     */
    public function isOnRoll(): bool
    {
        return \in_array($this, [self::ACTIVE, self::SUSPENDED], true);
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::SENT_FORTH => 'Sent forth',
            self::NON_MEMBER => 'No longer a member',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::ACTIVE => 'green',
            self::SUSPENDED => 'amber',
            self::BANNED => 'red',
            self::RETIRED => 'sky',
            self::SENT_FORTH => 'violet',
            self::NON_MEMBER => 'zinc',
        };
    }
}
