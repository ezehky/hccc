<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Which part of a payment a trace row records.
 */
enum PaymentTraceStepEnum: string
{
    use WithEnumHelpers;

    /** Asking the vendor for an access token (Monnify). */
    case AUTHENTICATE = 'authenticate';

    case INITIALIZE = 'initialize';
    case VERIFY = 'verify';
    case WEBHOOK = 'webhook';
    case REFUND = 'refund';
    case HEALTH = 'health';

    /** Creating or changing a split account, or fetching its bank list. */
    case SUBACCOUNT = 'subaccount';

    public function color(): string
    {
        return match ($this) {
            self::SUBACCOUNT => 'orange',
            self::AUTHENTICATE, self::HEALTH => 'zinc',
            self::INITIALIZE => 'blue',
            self::VERIFY => 'green',
            self::WEBHOOK => 'purple',
            self::REFUND => 'yellow',
        };
    }
}
