<?php

namespace App\Actions\Sync;

use App\Actions\SaveLeave;
use App\Enums\LeaveStatus;
use App\Models\Leave;

/**
 * The representative takes a leave request back. The leave is named by its id,
 * or by the `client_uuid` it was asked with.
 */
final readonly class LeaveCancellationSync implements SyncHandler
{
    public function __construct(private SaveLeave $leaves) {}

    public function references(array $record): array
    {
        return [$record['leave_client_uuid'] ?? null];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $data = SyncRules::check($record, [
            'leave_id' => ['required_without:leave_client_uuid', 'nullable', 'integer'],
            'leave_client_uuid' => ['nullable', 'uuid'],
        ]);

        $leave = Leave::query()
            ->where('user_id', $context->rep->id)
            ->where(isset($data['leave_id']) ? ['id' => $data['leave_id']] : ['client_uuid' => $data['leave_client_uuid']])
            ->lockForUpdate()
            ->first() ?? SyncRules::refuse('leave_id');

        if ($leave->status === LeaveStatus::Cancelled) {
            return SyncOutcome::duplicate($leave->id);
        }

        $this->leaves->cancel($leave);

        return SyncOutcome::updated($leave->id);
    }
}
