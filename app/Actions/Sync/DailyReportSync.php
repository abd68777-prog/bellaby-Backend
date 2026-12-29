<?php

namespace App\Actions\Sync;

use App\Actions\CloseStaleSession;
use App\Actions\RaiseFlag;
use App\Enums\CloseSource;
use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Exceptions\ApiException;
use App\Models\AttendanceSession;
use App\Models\DailyReport;
use App\Models\Flag;
use App\Support\BusinessCalendar;

/**
 * Ending the day and reporting on it are one act, when done that day. A day the
 * system closed takes its report later: written that same day, it ends the day
 * after all; written later, the day keeps the time it was closed.
 */
final readonly class DailyReportSync implements SyncHandler
{
    public function __construct(
        private RaiseFlag $flags,
        private BusinessCalendar $calendar,
        private CloseStaleSession $close,
    ) {}

    public function references(array $record): array
    {
        return [$record['session_client_uuid'] ?? null];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = DailyReport::query()->with('session')->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->session->rep_id === $context->rep->id
                ? SyncOutcome::duplicate($existing->id)
                : SyncRules::refuse('client_uuid');
        }

        $data = SyncRules::check($record, [
            'session_client_uuid' => ['required', 'uuid'],
            'top_result' => ['required', 'string', 'max:5000'],
            'top_problem' => ['required', 'string', 'max:5000'],
            'next_day_plan' => ['required', 'string', 'max:5000'],
            'submitted_at_device' => ['required', ...SyncRules::MOMENT],
            ...SyncRules::location('end_location', required: false),
        ]);

        $session = AttendanceSession::query()
            ->where(['client_uuid' => $data['session_client_uuid'], 'rep_id' => $context->rep->id])
            ->lockForUpdate()
            ->first() ?? throw new ApiException(ErrorCode::ReportSessionNotFound);

        // A day has one report, whatever the phone calls it.
        $report = $session->report()->first();

        if ($report !== null) {
            return SyncOutcome::duplicate($report->id);
        }

        $submittedAt = SyncRules::moment($data['submitted_at_device']);
        $report = DailyReport::query()->create([
            'client_uuid' => $record['client_uuid'],
            'attendance_session_id' => $session->id,
            'top_result' => $data['top_result'],
            'top_problem' => $data['top_problem'],
            'next_day_plan' => $data['next_day_plan'],
            'submitted_at_device' => $submittedAt,
            'received_at' => now(),
            'sync_batch_id' => $context->batch->id,
        ]);

        $writtenOn = $this->calendar->dateOf($submittedAt);
        // The representative ended that day in time, and the phone was offline.
        $endedInTime = $session->close_source === CloseSource::Auto && $writtenOn === $session->work_date;

        if ($session->ended_at !== null && ! $endedInTime) {
            return SyncOutcome::created($report->id);
        }

        // Written on a later day, it does not end a day still open: that one is
        // closed as if the server had got to it first.
        if ($session->ended_at === null && $writtenOn > $session->work_date) {
            $this->close->handle($session);

            return SyncOutcome::created($report->id, SyncOutcome::flagsOf(FlagRefType::AttendanceSession, $session->id));
        }

        $end = $data['end_location'] ?? null;
        $isMock = (bool) ($end['is_mock'] ?? false);
        $session->update([
            // A clock set back must not end the day before it began.
            'ended_at' => $submittedAt->max($session->started_at),
            'end_lat' => $end['lat'] ?? null,
            'end_lng' => $end['lng'] ?? null,
            'end_accuracy_m' => $end['accuracy_m'] ?? null,
            'end_is_mock' => $end === null ? null : $isMock,
            'close_source' => CloseSource::Manual,
        ]);
        Flag::autoClear(Flag::query()->about(FlagRefType::AttendanceSession, $session->id)->where('type', FlagType::AutoClosed));

        if ($isMock) {
            $this->flags->handle($context->rep, FlagType::MockLocation, FlagRefType::AttendanceSession, $session->id, ['provider' => null]);
        }

        return SyncOutcome::created($report->id, $isMock ? [FlagType::MockLocation] : []);
    }
}
