<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\SystemRole;
use App\Models\User;
use App\Support\AppRelease;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Http\Controllers\Mobile\MobileTestCase;

/**
 * The phone last named version 1.0.0; 1.2.0 is the oldest served.
 */
class EnsureAppVersionTest extends MobileTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireVersion('1.2.0');
    }

    public function test_an_old_app_is_refused_with_a_426_on_its_own_and_the_shared_routes(): void
    {
        foreach (['/api/v1/mobile/home', '/api/v1/mobile/sync/pull', '/api/v1/lookups', '/api/v1/me'] as $url) {
            $this->getJson($url)->assertStatus(Response::HTTP_UPGRADE_REQUIRED)->assertJsonPath('code', 'app_update_required');
        }

        // Before the record is looked up, so that nothing else is told.
        $this->getJson('/api/v1/transfers/999999')->assertStatus(Response::HTTP_UPGRADE_REQUIRED);
    }

    public function test_an_old_app_still_uploads_pushes_and_asks_what_to_download(): void
    {
        $this->getJson('/api/v1/mobile/config?app_version=1.0.0')->assertOk();
        $this->postJson('/api/v1/uploads')->assertUnprocessable();
        // Not built yet (BE-37, second stage).
        $this->postJson('/api/v1/mobile/sync/push')->assertStatus(Response::HTTP_NOT_IMPLEMENTED);
    }

    public function test_an_updated_app_is_served_without_signing_in_again(): void
    {
        $this->withHeader('X-App-Version', '1.2.0')->getJson('/api/v1/mobile/home')->assertOk();

        $this->assertSame('1.2.0', $this->device->refresh()->app_version);
    }

    public function test_without_a_readable_header_the_devices_version_counts(): void
    {
        $this->withHeader('X-App-Version', 'latest')->getJson('/api/v1/mobile/home')->assertStatus(Response::HTTP_UPGRADE_REQUIRED);

        $this->assertSame('1.0.0', $this->device->refresh()->app_version);

        $this->device->update(['app_version' => '1.3.0']);
        Auth::forgetGuards();
        $this->flushHeaders()->withToken($this->device->issueToken()->plainTextToken)->getJson('/api/v1/mobile/home')->assertOk();
    }

    public function test_a_web_user_is_not_asked_for_a_version(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Logistics)->create());

        $this->withHeader('X-App-Version', '0.0.1')->getJson('/api/v1/lookups')->assertOk();
    }

    public function test_versions_are_compared_number_by_number(): void
    {
        $this->assertTrue(AppRelease::isSupported('1.10.0'));
        $this->assertFalse(AppRelease::isSupported('1.1.9'));
    }
}
