<?php

namespace Tests\Feature\Jobs;

use App\Actions\AttachVisitPhoto;
use App\Enums\FlagType;
use App\Enums\PhotoStatus;
use App\Enums\UploadPurpose;
use App\Enums\VisitVerification;
use App\Jobs\FlagPendingPhotos;
use App\Models\Flag;
use App\Models\Upload;
use App\Models\Visit;

class FlagPendingPhotosTest extends ScheduledChecksTestCase
{
    public function test_a_photo_a_day_late_is_flagged_once(): void
    {
        $visit = $this->waiting();

        $this->travelTo('2027-03-10 06:59:00');
        FlagPendingPhotos::dispatchSync();
        $this->assertSame([], $this->flags());

        $this->travelTo('2027-03-10 07:00:00');
        FlagPendingPhotos::dispatchSync();
        FlagPendingPhotos::dispatchSync();

        $this->assertSame([['PHOTO_PENDING', 'OPEN', 'visit']], $this->flags());
        $this->assertEquals(['visit_id' => $visit->id, 'hours_pending' => 24], Flag::query()->sole()->details);
        $this->assertSame(VisitVerification::Flagged, $visit->refresh()->verification_status);
    }

    public function test_a_visit_already_decided_takes_no_flag(): void
    {
        $this->waiting(['decided_at' => '2027-03-09 08:00:00']);

        FlagPendingPhotos::dispatchSync();

        $this->assertSame([], $this->flags());
    }

    public function test_the_photo_that_arrives_returns_the_visit_to_sound(): void
    {
        $visit = $this->waiting();
        FlagPendingPhotos::dispatchSync();

        $this->arrive($visit);

        $this->assertSame([['PHOTO_PENDING', 'AUTO_CLEARED', 'visit']], $this->flags());
        $this->assertSame([PhotoStatus::Uploaded, VisitVerification::Ok], [$visit->refresh()->photo_status, $visit->verification_status]);
    }

    public function test_a_visit_with_another_flag_stays_flagged_when_its_photo_arrives(): void
    {
        $visit = $this->waiting();
        FlagPendingPhotos::dispatchSync();
        Flag::factory()->create(['type' => FlagType::OutOfRange, 'ref_id' => $visit->id]);

        $this->arrive($visit);

        $this->assertSame(VisitVerification::Flagged, $visit->refresh()->verification_status);
    }

    /**
     * A visit that arrived on Tuesday without its photo.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function waiting(array $attributes = []): Visit
    {
        return $this->visit($this->day('2027-03-09 06:00:00'), '2027-03-09 07:00:00', ['photo_status' => PhotoStatus::Pending, ...$attributes]);
    }

    private function arrive(Visit $visit): void
    {
        Upload::factory()->create(['user_id' => $this->rep->id, 'purpose' => UploadPurpose::VisitPhoto, 'visit_client_uuid' => $visit->client_uuid]);

        app(AttachVisitPhoto::class)->handle($this->rep->id, (string) $visit->client_uuid);
    }
}
