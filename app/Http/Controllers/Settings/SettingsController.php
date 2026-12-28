<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveSettings;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Resources\SettingsResource;
use App\Models\Setting;

class SettingsController extends Controller
{
    public function show(): SettingsResource
    {
        return new SettingsResource(Setting::valuesOf(SettingGroup::General));
    }

    public function update(UpdateSettingsRequest $request, SaveSettings $saveSettings): SettingsResource
    {
        return new SettingsResource($saveSettings->handle(SettingGroup::General, $request->validated()));
    }
}
