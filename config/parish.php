<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Parish clock
    |--------------------------------------------------------------------------
    |
    | Mass times and office hours are wall-clock times in this zone. Stored
    | instants are UTC; everything shown to a person is converted to this.
    |
    */

    'timezone' => env('PARISH_TIMEZONE', 'Africa/Lagos'),

    'currency' => env('PARISH_CURRENCY', 'NGN'),

    /*
    |--------------------------------------------------------------------------
    | Member numbers
    |--------------------------------------------------------------------------
    |
    | The prefix on every parishioner's card number: HCC-000124. Changing it
    | after cards are printed starts a second series rather than renumbering.
    |
    */

    'member_prefix' => env('PARISH_MEMBER_PREFIX', 'HCC'),

    /*
    |--------------------------------------------------------------------------
    | Self-registration
    |--------------------------------------------------------------------------
    |
    | Whether people may open their own accounts, until an administrator says
    | otherwise under Security. Off: the parish office and society leaders add
    | people to the register. The test suite turns it on in phpunit.xml, so the
    | kit's own sign-up flows stay covered.
    |
    */

    'self_registration' => (bool) env('PARISH_SELF_REGISTRATION', false),

    /*
    |--------------------------------------------------------------------------
    | Mass booking
    |--------------------------------------------------------------------------
    |
    | How far ahead occurrences are generated and may be booked, and how close
    | to a Mass a booking may still be made. Both are policy, not facts - the
    | parish should confirm them before launch.
    |
    */

    'mass' => [
        'horizon_days' => (int) env('PARISH_MASS_HORIZON_DAYS', 120),
        'cutoff_hours' => (int) env('PARISH_MASS_CUTOFF_HOURS', 12),
        'max_occurrences_per_booking' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Receipts
    |--------------------------------------------------------------------------
    */

    'receipt_prefix' => env('PARISH_RECEIPT_PREFIX', 'HCC'),

    /*
    |--------------------------------------------------------------------------
    | Private documents
    |--------------------------------------------------------------------------
    |
    | Transfer slips live on this disk. It must never be a public disk.
    |
    */

    'evidence_disk' => env('PARISH_EVIDENCE_DISK', 'local'),

];
