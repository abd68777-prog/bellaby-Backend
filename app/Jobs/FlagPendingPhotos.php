<?php

namespace App\Jobs;

use App\Actions\RaiseFlag;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\PhotoStatus;
use App\Enums\VisitVerification;
use App\Models\Flag;
use App\Models\Visit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Flags the visits whose photo never followed them.
 */
class FlagPendingPhotos implements ShouldQueue
{
    use Queueable;

    /**
     * How long a photo may take, from when its visit arrived.
     */
    private const int HOURS = 24;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(RaiseFlag $flags): void
    {
        Visit::query()
            ->where('photo_status', PhotoStatus::Pending)
            ->where('received_at', '<=', now()->subHours(self::HOURS))
            // One already decided takes no new flag: nobody could answer it.
            ->whereNull('decided_at')
            ->whereNotExists(Flag::query()
                ->whereColumn('flags.ref_id', 'visits.id')
                ->where(['flags.ref_type' => FlagRefType::Visit, 'flags.type' => FlagType::PhotoPending]))
            ->eachById(fn (Visit $visit) => $this->flag($visit->id, $flags));
    }

    private function flag(int $visitId, RaiseFlag $flags): void
    {
        DB::transaction(function () use ($visitId, $flags): void {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visitId);

            // The photo may have arrived meanwhile.
            if ($visit->photo_status !== PhotoStatus::Pending || $visit->decided_at !== null) {
                return;
            }

            $flags->handle($visit->rep, FlagType::PhotoPending, FlagRefType::Visit, $visit->id, [
                'visit_id' => $visit->id,
                'hours_pending' => (int) $visit->received_at?->diffInHours(now()),
            ]);

            if ($visit->verification_status === VisitVerification::Ok) {
                $visit->update(['verification_status' => VisitVerification::Flagged]);
            }
        });
    }
}
