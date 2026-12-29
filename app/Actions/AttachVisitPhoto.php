<?php

namespace App\Actions;

use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\PhotoStatus;
use App\Enums\UploadPurpose;
use App\Models\Flag;
use App\Models\Upload;
use App\Models\Visit;

/**
 * Joins a visit and its photo, which reach the server on their own and in any
 * order. Both sides call it once theirs is saved.
 */
final readonly class AttachVisitPhoto
{
    public function __construct(private UnflagVisit $unflag) {}

    public function handle(int $repId, string $visitClientUuid): void
    {
        $uploaded = Upload::query()
            ->where(['visit_client_uuid' => $visitClientUuid, 'user_id' => $repId, 'purpose' => UploadPurpose::VisitPhoto])
            ->exists();

        if (! $uploaded) {
            return;
        }

        $visit = Visit::query()->where(['client_uuid' => $visitClientUuid, 'rep_id' => $repId])->first();

        if ($visit === null) {
            return;
        }

        $visit->update(['photo_status' => PhotoStatus::Uploaded]);

        if (Flag::autoClear(Flag::query()->about(FlagRefType::Visit, $visit->id)->where('type', FlagType::PhotoPending)) > 0) {
            $this->unflag->handle($visit);
        }
    }
}
