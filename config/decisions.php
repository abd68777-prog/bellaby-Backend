<?php

use App\Support\PendingDecisions\DeviceChangeDecisions;
use App\Support\PendingDecisions\SecurityEventDecisions;

return [

    /*
    |--------------------------------------------------------------------------
    | Pending Decisions
    |--------------------------------------------------------------------------
    |
    | Classes that implement App\Support\PendingDecisions\PendingDecisionSource.
    | Together they fill the "waiting for my decision" inbox and its badge.
    |
    */

    'sources' => [
        DeviceChangeDecisions::class,
        SecurityEventDecisions::class,
    ],

];
