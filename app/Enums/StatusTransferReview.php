<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The verdict on one uploaded transfer slip.
 */
enum StatusTransferReview: int
{
    use WithEnumHelpers;

    case PENDING = 0;
    case APPROVED = 1;
    case REJECTED = 2;

    public function isPending(): bool
    {
        return $this === self::PENDING;
    }

    public function isApproved(): bool
    {
        return $this === self::APPROVED;
    }

    public function isRejected(): bool
    {
        return $this === self::REJECTED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PENDING => 'Transfer submitted, awaiting verification',
            self::APPROVED => 'Payment verified',
            self::REJECTED => 'Transfer rejected',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'amber',
            self::APPROVED => 'green',
            self::REJECTED => 'red',
        };
    }
}
