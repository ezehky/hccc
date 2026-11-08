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
    | Daily readings feed
    |--------------------------------------------------------------------------
    |
    | The readings, saint and Gospel commentary are fetched from Evangelizo once
    | a day for the days ahead, and credited on the readings page. A day the
    | parish has entered or saved by hand is never touched by the feed. "lang"
    | is Evangelizo's own code - AM is English (USCCB translation).
    |
    | "publish" puts a fetched day live straight away; off, it waits as a draft
    | for somebody to read and publish it.
    |
    | "keep_days" is how long a fetched day stays once its date has passed; the
    | nightly liturgy:prune deletes older ones. 0 keeps them all. Days the parish
    | entered or saved by hand are never pruned.
    |
    */

    'liturgy_feed' => [
        'enabled' => (bool) env('PARISH_LITURGY_FEED', true),
        'url' => env('PARISH_LITURGY_FEED_URL', 'https://feed.evangelizo.org/v2/reader.php'),
        'lang' => env('PARISH_LITURGY_FEED_LANG', 'AM'),
        'days_ahead' => (int) env('PARISH_LITURGY_FEED_DAYS', 7),
        'publish' => (bool) env('PARISH_LITURGY_FEED_PUBLISH', true),
        'keep_days' => (int) env('PARISH_LITURGY_FEED_KEEP_DAYS', 60),

        // The USCCB's own RSS: the last ten days in proper lectionary form -
        // psalm refrains, stanzas, the Alleluia verse. It never carries a day
        // ahead, so it replaces the readings of a day Evangelizo already filled
        // once the USCCB publishes it (04:30 US Eastern). liturgy:fetch-usccb.
        'usccb' => [
            'enabled' => (bool) env('PARISH_LITURGY_USCCB', true),
            'url' => env('PARISH_LITURGY_USCCB_URL', 'https://bible.usccb.org/readings.rss'),
        ],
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
