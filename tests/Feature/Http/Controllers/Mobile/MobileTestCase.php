<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\SettingGroup;
use App\Models\Device;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * The representative is signed in on their phone, as the app is: by its token.
 * Today is Wednesday 2027-03-10.
 */
abstract class MobileTestCase extends StockTestCase
{
    protected Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = Device::factory()->for($this->rep)->create(['app_version' => '1.0.0']);
        $this->signInApp($this->device);
    }

    protected function signInApp(Device $device): void
    {
        $token = $device->issueToken()->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($token);
    }

    protected function requireVersion(string $minimum): void
    {
        Setting::query()->create(['group' => SettingGroup::AppVersion, 'values' => [
            'min_app_version' => $minimum,
            'latest_app_version' => $minimum,
            'apk_url' => 'https://example.com/bellaby.apk',
        ]]);
    }
}
