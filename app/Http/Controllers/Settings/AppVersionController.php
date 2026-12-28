<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveSettings;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAppVersionRequest;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class AppVersionController extends Controller
{
    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => Setting::valuesOf(SettingGroup::AppVersion)]);
    }

    public function update(UpdateAppVersionRequest $request, SaveSettings $saveSettings): JsonResponse
    {
        return new JsonResponse(['data' => $saveSettings->handle(SettingGroup::AppVersion, $request->validated())]);
    }
}
