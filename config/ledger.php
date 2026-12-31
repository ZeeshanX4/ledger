<?php

return [

    /*
     * Nothing may post on or before this date. Once a period has been closed
     * and the figures handed over, changing a document from it would quietly
     * change what was filed; this makes the attempt fail instead. Null leaves
     * everything open.
     */
    'locked_until' => env('LEDGER_LOCKED_UNTIL'),

    /*
     * How much drift a posting may absorb as rounding before it is treated as
     * a mistake. Pennies are normal when a percentage fee is worked out.
     */
    'rounding_tolerance' => 0.05,

    /*
     * The application's models a journal line can name: who posted an entry,
     * and the supplier or employee a line is for. Null user means the auth
     * provider's model.
     */
    'models' => [
        'user' => null,
        'supplier' => null,
        'employee' => null,
    ],

    /*
     * Where the JSON API is mounted and what guards it. The application can
     * also leave this off and call Ledger\LedgerRoutes::register() inside its
     * own group.
     */
    'routes' => [
        'enabled' => false,
        'prefix' => 'api/ledger',
        'middleware' => ['api', 'auth'],
        'name' => 'ledger.',
    ],

];
