<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * A person's state of life in the Church.
 *
 * Not a workspace (UserTypeEnum) and not a role: it decides how somebody is
 * addressed and where they may be listed - only an ordained man can be
 * entered as clergy - never what they may open in the dashboard.
 */
enum VocationEnum: string
{
    use WithEnumHelpers;

    case PRIEST = 'priest';

    case DEACON = 'deacon';

    case SISTER = 'sister';

    case BROTHER = 'brother';

    case SEMINARIAN = 'seminarian';

    case LAITY = 'laity';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PRIEST => 'Priest',
            self::DEACON => 'Deacon',
            self::SISTER => 'Religious sister',
            self::BROTHER => 'Religious brother',
            self::SEMINARIAN => 'Seminarian',
            self::LAITY => 'Lay faithful',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::PRIEST, self::DEACON => 'violet',
            self::SISTER, self::BROTHER => 'sky',
            self::SEMINARIAN => 'amber',
            self::LAITY => 'zinc',
        };
    }

    /**
     * The usual form of address before the name, for a clergy list or a card.
     */
    public function title(): ?string
    {
        return match ($this) {
            self::PRIEST => 'Rev. Fr.',
            self::DEACON => 'Rev. Deacon',
            self::SISTER => 'Rev. Sr.',
            self::BROTHER => 'Bro.',
            self::SEMINARIAN => 'Sem.',
            self::LAITY => null,
        };
    }

    /**
     * Ordained: the only states that may be listed among the clergy.
     */
    public function isOrdained(): bool
    {
        return \in_array($this, [self::PRIEST, self::DEACON], true);
    }

    public function isSeminarian(): bool
    {
        return $this === self::SEMINARIAN;
    }

    public function isLaity(): bool
    {
        return $this === self::LAITY;
    }
}
