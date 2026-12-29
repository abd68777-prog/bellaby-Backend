<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\DailyReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds to a report, which itself does not change once sent.
 */
final readonly class AddDailyReportNote
{
    public function handle(User $user, DailyReport $report, string $text): void
    {
        DB::transaction(function () use ($user, $report, $text): void {
            $report->notes()->create(['user_id' => $user->id, 'text' => $text]);
            $report->recordAudit(AuditAction::DailyReportAddNote, after: ['text' => $text]);
        });
    }
}
