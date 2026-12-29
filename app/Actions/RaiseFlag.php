<?php

namespace App\Actions;

use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\NotificationType;
use App\Enums\SettingGroup;
use App\Models\Flag;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\Notification;

/**
 * The one way a flag comes to be: with its deadline, and monitoring told.
 */
final readonly class RaiseFlag
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * A record carries one flag of a type: raised again, it is the same one.
     * What may happen to a record again and again is told apart by its occurrence.
     *
     * @param  User  $subject  Whose record it is.
     * @param  array<string, mixed>  $details  The keys the contract names for the type.
     */
    public function handle(User $subject, FlagType $type, FlagRefType $refType, int $refId, array $details, string $occurrence = ''): Flag
    {
        $hours = (int) Setting::valuesOf(SettingGroup::General)['flag_handling_work_hours'];

        $flag = Flag::query()->firstOrCreate(
            ['ref_type' => $refType, 'ref_id' => $refId, 'type' => $type, 'occurrence' => $occurrence],
            ['subject_user_id' => $subject->id, 'details' => $details, 'due_at' => $this->calendar->addWorkHours(now(), $hours)],
        );

        if ($flag->wasRecentlyCreated) {
            Notification::send(
                User::permission(Flag::DECIDE)->whereNull('deactivated_at')->get(),
                (new UserNotification(NotificationType::FlagRaised, "{$type->label()}: {$subject->name}", $flag->id))->afterCommit(),
            );
        }

        return $flag;
    }
}
