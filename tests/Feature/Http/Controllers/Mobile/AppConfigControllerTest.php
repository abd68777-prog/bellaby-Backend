<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\SettingGroup;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AppConfigControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/mobile/config';

    public function test_anyone_learns_the_versions_and_the_servers_clock(): void
    {
        $this->travelTo('2027-03-10 09:00:00');

        $this->getJson(self::URL.'?app_version=1.0.0')->assertOk()->assertExactJson(['data' => [
            'min_supported_version' => '0.0.0',
            'latest_version' => '0.0.0',
            'force_update' => false,
            'apk_url' => null,
            'server_time' => '2027-03-10T09:00:00Z',
            'server_epoch_ms' => 1804669200000,
            'clock_skew_minutes' => 5,
        ]]);
    }

    #[TestWith(['1.9.0', true])]
    #[TestWith(['1.10.0', false])]
    #[TestWith(['1.10.1', false])]
    #[TestWith(['2.0.0', false])]
    public function test_an_app_older_than_the_oldest_served_must_update(string $version, bool $mustUpdate): void
    {
        Setting::query()->create(['group' => SettingGroup::AppVersion, 'values' => [
            'min_app_version' => '1.10.0', 'latest_app_version' => '1.11.0', 'apk_url' => 'https://example.com/bellaby.apk',
        ]]);

        $this->getJson(self::URL."?app_version={$version}")->assertOk()
            ->assertJsonPath('data.force_update', $mustUpdate)
            ->assertJsonPath('data.latest_version', '1.11.0')
            ->assertJsonPath('data.apk_url', 'https://example.com/bellaby.apk');
    }

    #[TestWith([''])]
    #[TestWith(['?app_version=1.2'])]
    #[TestWith(['?app_version=v1.2.0'])]
    public function test_a_missing_or_malformed_version_receives_a_422(string $query): void
    {
        $this->getJson(self::URL.$query)->assertUnprocessable()->assertJsonValidationErrors('app_version');
    }
}
