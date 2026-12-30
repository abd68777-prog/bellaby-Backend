<?php

return [

    /*
    | The proxies in front of the server, separated by commas, or "*" for any.
    | A visitor's address is read from the headers of these alone. Without them
    | everyone behind a proxy counts as one visitor in the rate limits.
    */
    'proxies' => env('TRUSTED_PROXIES'),

];
