<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | The two security schemes of the API contract. Web users send a Clerk
    | session token (`auth:clerk`), field representatives a Sanctum token bound
    | to their device (`auth:rep`), and `auth:clerk,rep` accepts either one.
    |
    */

    'defaults' => [
        'guard' => 'clerk',
    ],

    'guards' => [
        'clerk' => [
            'driver' => 'clerk',
        ],

        'rep' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => User::class,
        ],
    ],

];
