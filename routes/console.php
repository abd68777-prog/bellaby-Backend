<?php

use App\Jobs\CloseMonths;
use App\Jobs\CloseStaleSessions;
use App\Jobs\CloseStaleVisits;
use App\Jobs\FlagAttendance;
use App\Jobs\FlagPendingPhotos;
use App\Jobs\PreparePeriodicReports;
use App\Jobs\RecordLowStock;
use App\Jobs\SendScheduledAlert;
use App\Models\IdempotencyKey;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, OtpCode::class]])->hourly();

// What the app never sent: visits and days left open, photos that did not
// follow, and work days missed.
foreach ([CloseStaleVisits::class, CloseStaleSessions::class, FlagPendingPhotos::class] as $job) {
    Schedule::job(new $job)->name(class_basename($job))->hourly()->onOneServer();
}

Schedule::job(new FlagAttendance)
    ->name(class_basename(FlagAttendance::class))
    ->dailyAt(config()->string('alerts.daily_at'))
    ->timezone(config()->string('app.business_timezone'))
    ->onOneServer();

// Soon after midnight, when a day or a month is over. The stock first: the
// scores read it.
foreach (['00:10' => RecordLowStock::class, '00:30' => CloseMonths::class, '00:40' => PreparePeriodicReports::class] as $time => $job) {
    Schedule::job(new $job)
        ->name(class_basename($job))
        ->dailyAt($time)
        ->timezone(config()->string('app.business_timezone'))
        ->onOneServer();
}

foreach (config()->array('alerts.daily') as $alertClass) {
    Schedule::job(new SendScheduledAlert($alertClass))
        ->name('alert:'.class_basename($alertClass))
        ->dailyAt(config()->string('alerts.daily_at'))
        ->timezone(config()->string('app.business_timezone'))
        ->onOneServer();
}
