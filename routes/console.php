<?php

use App\Jobs\SendScheduledAlert;
use App\Models\IdempotencyKey;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, OtpCode::class]])->hourly();

foreach (config()->array('alerts.daily') as $alertClass) {
    Schedule::job(new SendScheduledAlert($alertClass))
        ->name('alert:'.class_basename($alertClass))
        ->dailyAt(config()->string('alerts.daily_at'))
        ->timezone(config()->string('app.business_timezone'))
        ->onOneServer();
}
