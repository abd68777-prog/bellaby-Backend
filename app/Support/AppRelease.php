<?php

namespace App\Support;

use App\Enums\SettingGroup;
use App\Models\Setting;

/**
 * Which versions of the app are still served.
 */
final class AppRelease
{
    /**
     * The contract's `MAJOR.MINOR.PATCH`.
     */
    public const string VERSION_PATTERN = '/^\d{1,5}\.\d{1,5}\.\d{1,5}$/';

    /**
     * Compared number by number: 1.10.0 is newer than 1.9.0.
     */
    public static function isSupported(string $version): bool
    {
        return version_compare($version, Setting::valuesOf(SettingGroup::AppVersion)['min_app_version'], '>=');
    }
}
