<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * What the money was for.
 *
 * This is the column the admin filters and reports on, so a project adding a
 * domain adds its cases here rather than inventing a second classification
 * alongside it. The parish cases double as the purpose on a payment allocation:
 * one payment can be split across several of them.
 */
enum TransactionGroupEnum: string
{
    use WithEnumHelpers;

    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case PURCHASE = 'purchase';
    case REFUND = 'refund';

    /** A manual correction by an administrator, always evidenced in the log. */
    case ADJUSTMENT = 'adjustment';

    // Parish receipts
    case MASS_OFFERING = 'mass-offering';
    case HARVEST_LEVY = 'harvest-levy';
    case TITHE = 'tithe';
    case PROJECT = 'project';
    case DONATION = 'donation';
    case THANKSGIVING = 'thanksgiving';

    /** Paying off a pledge to an appeal, or one the payer describes. */
    case PLEDGE = 'pledge';

    public function isDeposit(): bool
    {
        return $this === self::DEPOSIT;
    }

    public function isWithdrawal(): bool
    {
        return $this === self::WITHDRAWAL;
    }

    public function isPurchase(): bool
    {
        return $this === self::PURCHASE;
    }

    public function isRefund(): bool
    {
        return $this === self::REFUND;
    }

    public function isAdjustment(): bool
    {
        return $this === self::ADJUSTMENT;
    }

    public function isMassOffering(): bool
    {
        return $this === self::MASS_OFFERING;
    }

    public function isHarvestLevy(): bool
    {
        return $this === self::HARVEST_LEVY;
    }

    public function isProject(): bool
    {
        return $this === self::PROJECT;
    }

    /**
     * The purposes a giver can pick on the public Give page. A Mass offering is
     * deliberately absent — it is taken on the booking that it pays for, never as
     * a free-standing gift — and so is the harvest levy, which has its own page.
     *
     * @return array<int, self>
     */
    public static function givingPurposes(): array
    {
        return [self::DONATION, self::TITHE, self::THANKSGIVING, self::PROJECT, self::PLEDGE];
    }

    /**
     * Everything that counts as parish income in a report.
     *
     * @return array<int, self>
     */
    public static function parishPurposes(): array
    {
        return [self::MASS_OFFERING, self::HARVEST_LEVY, self::TITHE, self::PROJECT, self::DONATION, self::THANKSGIVING, self::PLEDGE];
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::DONATION => 'Free-will donation',
            self::PROJECT => 'Project donation',
            self::PLEDGE => 'Pledge redemption',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * Colors
     */
    public function color(): string
    {
        return match ($this) {
            self::DEPOSIT, self::TITHE => 'green',
            self::WITHDRAWAL => 'red',
            self::PURCHASE, self::PROJECT => 'blue',
            self::REFUND => 'yellow',
            self::ADJUSTMENT => 'gray',
            self::MASS_OFFERING => 'purple',
            self::HARVEST_LEVY => 'amber',
            self::DONATION, self::THANKSGIVING => 'sky',
            self::PLEDGE => 'indigo',
        };
    }
}
