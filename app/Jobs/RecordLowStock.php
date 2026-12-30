<?php

namespace App\Jobs;

use App\Support\BusinessCalendar;
use App\Support\Stock\LowStock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Notes how many items each day ended with below their minimum, for the score
 * of logistics. The days of runs that were missed are filled in.
 */
class RecordLowStock implements ShouldQueue
{
    use Queueable;

    /**
     * How far back it fills in.
     */
    private const int DAYS = 31;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(BusinessCalendar $calendar, LowStock $lowStock): void
    {
        $yesterday = CarbonImmutable::parse($calendar->today())->subDay();
        $last = DB::table('low_stock_days')->max('date');
        // The first run has nothing before it to fill in.
        $day = $last === null ? $yesterday : CarbonImmutable::parse($last)->addDay()->max($yesterday->subDays(self::DAYS - 1));

        for (; $day <= $yesterday; $day = $day->addDay()) {
            $date = $day->toDateString();
            DB::table('low_stock_days')->insertOrIgnore([
                'date' => $date,
                'items_count' => $lowStock->count($calendar->endOfDay($date)->subSecond()),
            ]);
        }
    }
}
