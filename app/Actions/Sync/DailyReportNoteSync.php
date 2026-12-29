<?php

namespace App\Actions\Sync;

use App\Models\DailyReport;
use App\Models\DailyReportNote;
use Illuminate\Database\Eloquent\Builder;

/**
 * A note the representative adds to one of their reports.
 */
final readonly class DailyReportNoteSync implements SyncHandler
{
    public function references(array $record): array
    {
        return [$record['report_client_uuid'] ?? null];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = DailyReportNote::query()->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->user_id === $context->rep->id
                ? SyncOutcome::duplicate($existing->id)
                : SyncRules::refuse('client_uuid');
        }

        $data = SyncRules::check($record, [
            'report_client_uuid' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:2000'],
        ]);

        $report = DailyReport::query()
            ->where('client_uuid', $data['report_client_uuid'])
            ->whereHas('session', fn (Builder $session) => $session->where('rep_id', $context->rep->id))
            ->first() ?? SyncRules::refuse('report_client_uuid');

        $note = DailyReportNote::query()->create([
            'client_uuid' => $record['client_uuid'],
            'daily_report_id' => $report->id,
            'user_id' => $context->rep->id,
            'text' => $data['text'],
        ]);

        return SyncOutcome::created($note->id);
    }
}
