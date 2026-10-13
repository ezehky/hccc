<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Where a Mass booking stands as a booking.
 *
 * Deliberately separate from the payment's own status: a verified card payment
 * does not make a booking confirmed if the catechist must still approve it, and
 * a cancelled booking does not un-receive the money.
 */
enum StatusMassBooking: int
{
    use WithEnumHelpers;

    case CANCELLED = 0;
    case CONFIRMED = 1;

    /** Checkout opened, no verified money yet. */
    case AWAITING_PAYMENT = 2;

    /** A transfer slip or an approval is waiting on staff. */
    case AWAITING_REVIEW = 3;

    case COMPLETED = 4;
    case CANCELLATION_REQUESTED = 5;

    public function isCancelled(): bool
    {
        return $this === self::CANCELLED;
    }

    public function isConfirmed(): bool
    {
        return $this === self::CONFIRMED;
    }

    public function isAwaitingPayment(): bool
    {
        return $this === self::AWAITING_PAYMENT;
    }

    public function isAwaitingReview(): bool
    {
        return $this === self::AWAITING_REVIEW;
    }

    public function isCompleted(): bool
    {
        return $this === self::COMPLETED;
    }

    public function isCancellationRequested(): bool
    {
        return $this === self::CANCELLATION_REQUESTED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::AWAITING_REVIEW => 'Awaiting verification',
            self::CONFIRMED => 'Mass booking confirmed',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::CANCELLED => 'red',
            self::CONFIRMED => 'green',
            self::AWAITING_PAYMENT => 'amber',
            self::AWAITING_REVIEW => 'blue',
            self::COMPLETED => 'zinc',
            self::CANCELLATION_REQUESTED => 'orange',
        };
    }

    /**
     * Still holding a place at its Masses. A cancelled booking has let go of its
     * places, so capacity counts and today's list both leave it out.
     */
    public function isActive(): bool
    {
        return $this !== self::CANCELLED;
    }

    /**
     * @return array<int, self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => $case->isActive()));
    }
}
