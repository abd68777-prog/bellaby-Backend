<?php

namespace App\Alerts;

use App\Enums\FlagStatus;
use App\Enums\NotificationType;
use App\Models\Flag;
use App\Models\User;
use App\Support\BusinessCalendar;

/**
 * Open flags whose time to handle ends within a work day, or ended, told to
 * those who handle them.
 */
final readonly class FlagDueSoonAlert implements ScheduledAlert
{
    /**
     * Until the next daily run, whatever days off come between.
     */
    private const int WORK_HOURS_AHEAD = 24;

    public function __construct(private BusinessCalendar $calendar) {}

    public function type(): NotificationType
    {
        return NotificationType::FlagDueSoon;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $handlers = User::permission(Flag::DECIDE)->whereNull('deactivated_at')->get();
        $flags = Flag::query()
            ->where('status', FlagStatus::Open)
            ->where('due_at', '<=', $this->calendar->addWorkHours(now(), self::WORK_HOURS_AHEAD))
            ->with('subject');

        foreach ($flags->lazyById() as $flag) {
            yield new DueAlert($flag->id, "{$flag->type->label()}: {$flag->subject->name}", $handlers);
        }
    }
}
