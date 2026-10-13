<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The announcement workflow. Society officers can only ever reach SUBMITTED;
 * APPROVED is a reviewer's decision, and only an approved notice inside its
 * publication window is ever shown to the public.
 */
enum StatusNotice: int
{
    use WithEnumHelpers;

    case DRAFT = 0;

    /** Waiting in the review queue. */
    case SUBMITTED = 1;

    case APPROVED = 2;

    /** Sent back with a reason. */
    case REJECTED = 3;

    case ARCHIVED = 4;

    public function isDraft(): bool
    {
        return $this === self::DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this === self::SUBMITTED;
    }

    public function isApproved(): bool
    {
        return $this === self::APPROVED;
    }

    public function isRejected(): bool
    {
        return $this === self::REJECTED;
    }

    public function isArchived(): bool
    {
        return $this === self::ARCHIVED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::SUBMITTED => 'In review',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::DRAFT, self::ARCHIVED => 'zinc',
            self::SUBMITTED => 'blue',
            self::APPROVED => 'green',
            self::REJECTED => 'red',
        };
    }
}
