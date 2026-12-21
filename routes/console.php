<?php

use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->hourly();
