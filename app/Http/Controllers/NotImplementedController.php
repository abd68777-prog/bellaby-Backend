<?php

namespace App\Http\Controllers;

/**
 * Holds the place of a contract operation whose task is not done yet.
 */
class NotImplementedController extends Controller
{
    public function __invoke(): never
    {
        abort(501);
    }
}
