<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * An office in a society's executive. Each one is held in a single society,
 * for a term, and the terms are kept after they end.
 *
 * The president and the secretary carry the society: either of them, current
 * or past, can hand the offices over at a change of executive (see
 * SocietyService::canAppoint()), and both always see the roster.
 */
enum SocietyOfficerEnum: string
{
    use WithEnumHelpers;

    case PRESIDENT = 'president';

    case VICE_PRESIDENT = 'vice_president';

    case SECRETARY = 'secretary';

    case ASSISTANT_SECRETARY = 'assistant_secretary';

    case FINANCIAL_SECRETARY = 'financial_secretary';

    case TREASURER = 'treasurer';

    case PRO = 'pro';

    case WELFARE = 'welfare';

    case PROVOST = 'provost';

    case SPIRITUAL_DIRECTOR = 'spiritual_director';

    case PATRON = 'patron';

    case EX_OFFICIO = 'ex_officio';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PRO => 'Public Relations Officer',
            self::WELFARE => 'Welfare Officer',
            self::EX_OFFICIO => 'Ex-officio',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function isPresident(): bool
    {
        return $this === self::PRESIDENT;
    }

    public function isSecretary(): bool
    {
        return $this === self::SECRETARY;
    }

    /**
     * The two offices that may appoint the next executive, and that see the
     * roster without being granted it.
     */
    public function carriesSociety(): bool
    {
        return \in_array($this, [self::PRESIDENT, self::SECRETARY], true);
    }

    /**
     * The offices that keep the society's stock: the president, the financial
     * secretary and the treasurer hold its inventory. Its bank accounts are
     * the president's, and whoever else the president names
     * (SocietyOfficer::managesAccounts()).
     */
    public function keepsAccounts(): bool
    {
        return \in_array($this, [self::PRESIDENT, self::FINANCIAL_SECRETARY, self::TREASURER], true);
    }

    /**
     * Held by one person at a time. Appointing somebody to it ends the current
     * holder's term; a patron or an ex-officio seat can be shared.
     */
    public function isSingleSeat(): bool
    {
        return ! \in_array($this, [self::PATRON, self::EX_OFFICIO], true);
    }

    /**
     * Shown first, in this order, wherever an executive is listed.
     */
    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }
}
