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

    /**
     * On the roll but still proving themselves - a newcomer the society or zone
     * is getting to know before taking them in fully.
     */
    case PROBATION = 7;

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

    public function isProbation(): bool
    {
        return $this === self::PROBATION;
    }

    /**
     * In the order an officer reads them: the standings on the roll first, then
     * the ways off it.
     *
     * @return array<int, self>
     */
    public static function ordered(): array
    {
        return [self::ACTIVE, self::PROBATION, self::SUSPENDED, self::RETIRED, self::SENT_FORTH, self::NON_MEMBER, self::BANNED];
    }

    /**
     * Still counted on the society's roll. Probation is a trial, a suspension
     * a pause - neither is a departure; every other standing has left the roll.
     *
     * @return array<int, self>
     */
    public static function onRoll(): array
    {
        return [self::ACTIVE, self::PROBATION, self::SUSPENDED];
    }

    public function isOnRoll(): bool
    {
        return \in_array($this, self::onRoll(), true);
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::SENT_FORTH => 'Sent forth',
            self::NON_MEMBER => 'No longer a member',
            self::PROBATION => 'On probation',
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
            self::PROBATION => 'yellow',
        };
    }
}
