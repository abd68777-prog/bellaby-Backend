<?php

namespace App\Actions;

use App\Enums\NotificationType;
use App\Enums\SettingGroup;
use App\Enums\UserType;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final readonly class SaveSettings
{
    /**
     * Changes the given settings and leaves the rest. Saving what is already
     * in force logs nothing.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed> The group's settings in force.
     */
    public function handle(SettingGroup $group, array $changes): array
    {
        [$before, $after] = DB::transaction(function () use ($group, $changes): array {
            Setting::query()->createOrFirst(['group' => $group], ['values' => []]);
            $setting = Setting::query()->where('group', $group)->lockForUpdate()->firstOrFail();

            $before = $setting->effectiveValues();
            $after = array_replace_recursive($before, $changes);

            if ($after !== $before) {
                $values = array_replace_recursive($setting->values, $changes);
                $setting->audited($group->auditAction(), fn () => $setting->update(['values' => $values]));
            }

            return [$before, $after];
        });

        if ($group === SettingGroup::AppVersion) {
            $this->announceNewVersion($before['latest_app_version'], $after['latest_app_version']);
        }

        return $after;
    }

    private function announceNewVersion(string $previous, string $latest): void
    {
        if (version_compare($latest, $previous, '<=')) {
            return;
        }

        Notification::send(
            User::query()->where('type', UserType::Rep)->whereNull('deactivated_at')->get(),
            new UserNotification(NotificationType::AppUpdateAvailable, $latest),
        );
    }
}
