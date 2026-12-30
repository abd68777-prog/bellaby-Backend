<?php

namespace Tests\Feature\Alerts;

use App\Actions\SaveLegalDocument;
use App\Alerts\LegalDocumentExpiringAlert;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Jobs\SendScheduledAlert;
use App\Models\LegalDocument;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LegalDocumentExpiringAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_is_told_once_for_each_last_day(): void
    {
        $this->travelTo('2027-03-10 05:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $legal = User::factory()->withRole(SystemRole::Legal)->create();
        $left = User::factory()->withRole(SystemRole::Legal)->create(['deactivated_at' => now()]);
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $document = fn (?string $expiresOn, array $state = []): LegalDocument => LegalDocument::factory()->create(['title' => 'ترخيص', 'expires_on' => $expiresOn, ...$state]);
        $soon = $document('2027-04-09');
        $today = $document('2027-03-10');
        $document('2027-04-10');
        $document('2027-03-09');
        $document(null);
        $document('2027-03-20', ['alert_days' => 5]);
        LegalDocument::factory()->intentionallyExpired()->create(['expires_on' => '2027-03-20']);
        $told = fn (): array => Notification::sent($legal, UserNotification::class)->map(fn (UserNotification $sent): ?int => $sent->refId)->all();

        $this->send();
        $this->send();

        $this->assertSame([$today->id, $soon->id], $told());
        $last = Notification::sent($legal, UserNotification::class)->last();
        $this->assertSame([NotificationType::LegalDocumentExpiring, 'ترخيص: 2027-04-09'], [$last?->type, $last?->body]);
        Notification::assertNotSentTo([$left, $executive], UserNotification::class);

        // Renewed until a day that is near as well.
        app(SaveLegalDocument::class)->addVersion($legal, $today, [
            'reason' => 'x', 'expires_on' => '2027-03-30', 'file_upload_id' => Upload::factory()->create(['purpose' => UploadPurpose::LegalDocument])->id,
        ]);
        $this->send();
        $this->assertSame([$today->id, $soon->id, $today->id], $told());
    }

    public function test_it_runs_daily(): void
    {
        $this->assertContains(LegalDocumentExpiringAlert::class, config()->array('alerts.daily'));
    }

    private function send(): void
    {
        app()->call([new SendScheduledAlert(LegalDocumentExpiringAlert::class), 'handle']);
    }
}
