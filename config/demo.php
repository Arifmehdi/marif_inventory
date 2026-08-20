<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo Sign-In Helper
    |--------------------------------------------------------------------------
    |
    | When enabled, the login screen is pre-filled with the seeded demo
    | administrator and offers one-click switching between the demo account for
    | each role. This is a development convenience only: it defaults to on for
    | a local APP_ENV and is force-disabled in production regardless of how
    | these values are set. Turn it off explicitly with DEMO_LOGIN=false.
    |
    */

    'enabled' => (bool) env('DEMO_LOGIN', env('APP_ENV') === 'local'),

    /*
    | The shared password given to every seeded demo account.
    */
    'password' => (string) env('DEMO_PASSWORD', 'password'),

    /*
    | Domain used to build the demo account email addresses.
    */
    'domain' => (string) env('DEMO_DOMAIN', 'stockledger.test'),

];
