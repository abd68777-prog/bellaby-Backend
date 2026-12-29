<?php

namespace App\Http\Controllers\Mobile;

use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\ShowAppConfigRequest;
use App\Models\Setting;
use App\Support\AppRelease;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * What the app asks when it opens, before anyone signs in.
 */
class AppConfigController extends Controller
{
    public function __invoke(ShowAppConfigRequest $request): JsonResponse
    {
        $release = Setting::valuesOf(SettingGroup::AppVersion);
        $now = CarbonImmutable::now();

        return new JsonResponse(['data' => [
            'min_supported_version' => $release['min_app_version'],
            'latest_version' => $release['latest_app_version'],
            'force_update' => ! AppRelease::isSupported($request->validated('app_version')),
            'apk_url' => $release['apk_url'],
            'server_time' => $now->toIso8601ZuluString(),
            'server_epoch_ms' => $now->getTimestampMs(),
            'clock_skew_minutes' => (int) Setting::valuesOf(SettingGroup::General)['clock_skew_minutes'],
        ]]);
    }
}
