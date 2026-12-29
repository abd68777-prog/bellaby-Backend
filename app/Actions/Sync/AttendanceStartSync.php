<?php

namespace App\Actions\Sync;

use App\Actions\RaiseFlag;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Support\BusinessCalendar;

/**
 * A day of work begins.
 */
final readonly class AttendanceStartSync implements SyncHandler
{
    public function __construct(
        private BusinessCalendar $calendar,
        private RaiseFlag $flags,
    ) {}

    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = AttendanceSession::query()->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->rep_id === $context->rep->id
                ? SyncOutcome::duplicate($existing->id, SyncOutcome::flagsOf(FlagRefType::AttendanceSession, $existing->id))
                : SyncRules::refuse('client_uuid');
        }

        $data = SyncRules::check($record, [
            'started_at' => ['required', ...SyncRules::MOMENT],
            ...SyncRules::location('location'),
            'planned_visits' => ['required', 'integer', 'between:0,65535'],
        ]);

        $startedAt = SyncRules::moment($data['started_at']);
        $workDate = $this->calendar->dateOf($startedAt);
        $isMock = (bool) ($data['location']['is_mock'] ?? false);

        $session = AttendanceSession::query()->create([
            'client_uuid' => $record['client_uuid'],
            'rep_id' => $context->rep->id,
            'work_date' => $workDate,
            'planned_visits' => (int) $data['planned_visits'],
            'started_at' => $startedAt,
            'start_lat' => $data['location']['lat'],
            'start_lng' => $data['location']['lng'],
            'start_accuracy_m' => $data['location']['accuracy_m'],
            'start_is_mock' => $isMock,
            'is_holiday' => $this->calendar->isDayOff($workDate),
        ]);

        // The day was flagged as missed while the phone had yet to send it.
        Flag::autoClear(Flag::query()
            ->about(FlagRefType::User, $context->rep->id)
            ->where(['type' => FlagType::Attendance, 'occurrence' => $workDate]));

        if ($isMock) {
            $this->flags->handle($context->rep, FlagType::MockLocation, FlagRefType::AttendanceSession, $session->id, ['provider' => null]);
        }

        return SyncOutcome::created($session->id, SyncOutcome::flagsOf(FlagRefType::AttendanceSession, $session->id));
    }
}
