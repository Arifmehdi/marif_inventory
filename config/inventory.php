<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | Symbol and placement used when money is rendered in the interface.
    | Amounts are stored as plain decimals, so changing this only affects
    | presentation.
    |
    */

    'currency' => [
        'symbol' => (string) env('CURRENCY_SYMBOL', '৳'),
        'code' => (string) env('CURRENCY_CODE', 'BDT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stock Warnings
    |--------------------------------------------------------------------------
    |
    | How many days ahead a batch counts as "expiring soon" on the dashboard
    | and in the stock reports.
    |
    */

    'expiry_warning_days' => (int) env('EXPIRY_WARNING_DAYS', 30),

];
