<?php

namespace App\Jobs;

use App\Actions\RaiseFlag;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\SettingGroup;
use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use App\Models\Setting;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Ends the visits whose end the phone never sent. Nothing leaves the
 * representative's bag: that waits for the phone's own end, which still counts.
 */
class CloseStaleVisits implements ShouldQueue
{
    use Queueable;

    /**
     * How long the contract gives the phone, from the start of the visit.
     */
    private const int HOURS = 24;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(RaiseFlag $flags): void
    {
        $lasts = (int) Setting::valuesOf(SettingGroup::General)['visit_auto_close_hours'];

        Visit::query()
            ->whereNull('ended_at')
            // Only what the app sent.
            ->whereNotNull('attendance_session_id')
            ->where('started_at', '<=', now()->subHours(self::HOURS))
            ->eachById(fn (Visit $visit) => $this->close($visit->id, $lasts, $flags));
    }

    private function close(int $visitId, int $lasts, RaiseFlag $flags): void
    {
        DB::transaction(function () use ($visitId, $lasts, $flags): void {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visitId);

            // The phone's end may have arrived meanwhile.
            if ($visit->ended_at !== null) {
                return;
            }

            $visit->update([
                'ended_at' => CarbonImmutable::instance($visit->started_at)->addHours($lasts),
                'end_source' => VisitEndSource::AutoServer,
                'verification_status' => $visit->verification_status === VisitVerification::Ok && $visit->decided_at === null
                    ? VisitVerification::Flagged
                    : $visit->verification_status,
            ]);

            $flags->handle($visit->rep, FlagType::AutoClosed, FlagRefType::Visit, $visit->id, [
                'source' => VisitEndSource::AutoServer->value,
                'hours' => self::HOURS,
            ]);
        });
    }
}
