<?php

namespace Tests\Feature\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppVersionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/settings/app-version';

    private const array INPUT = ['min_app_version' => '1.9.0', 'latest_app_version' => '1.10.0', 'apk_url' => 'https://files.example.com/bellaby-1.10.0.apk'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, self::INPUT)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, self::INPUT)->assertUnauthorized();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_before_the_first_release_no_version_is_too_old(): void
    {
        // The contract requires a link, and there is none to give yet.
        $this->withoutContractCheck();

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', ['min_app_version' => '0.0.0', 'latest_app_version' => '0.0.0', 'apk_url' => null]);
    }

    public function test_the_versions_are_saved_and_logged(): void
    {
        $this->putJson(self::URL, self::INPUT)->assertOk()->assertJsonPath('data', self::INPUT);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', self::INPUT);
        $this->assertSame(AuditAction::AppVersionUpdate, AuditLog::query()->sole()->action);
    }

    public function test_the_representatives_hear_of_a_newer_version_only(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $closed = User::factory()->rep()->deactivated()->create();

        $this->putJson(self::URL, self::INPUT)->assertOk();
        // The same release again, under another link.
        $this->putJson(self::URL, [...self::INPUT, 'apk_url' => 'https://files.example.com/fixed.apk'])->assertOk();

        Notification::assertSentToTimes($rep, UserNotification::class, 1);
        Notification::assertSentTo($rep, fn (UserNotification $notification): bool => $notification->type === NotificationType::AppUpdateAvailable);
        Notification::assertNotSentTo($closed, UserNotification::class);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'no minimum' => [['min_app_version' => null], 'min_app_version'],
            'two parts' => [['latest_app_version' => '1.10'], 'latest_app_version'],
            'no link' => [['apk_url' => ''], 'apk_url'],
            'not https' => [['apk_url' => 'http://files.example.com/app.apk'], 'apk_url'],
            'not a link' => [['apk_url' => 'app.apk'], 'apk_url'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $changes, string $field): void
    {
        $this->putJson(self::URL, [...self::INPUT, ...$changes])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_a_minimum_above_the_latest_receives_a_422(): void
    {
        $this->putJson(self::URL, [...self::INPUT, 'min_app_version' => '1.11.0'])->assertUnprocessable()
            ->assertJsonPath('code', 'min_above_latest')
            ->assertJsonValidationErrors('min_app_version');
    }
}
