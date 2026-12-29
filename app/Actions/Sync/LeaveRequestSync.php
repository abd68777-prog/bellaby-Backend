<?php

namespace App\Actions\Sync;

use App\Actions\SaveLeave;
use App\Models\Leave;

/**
 * The representative asks for a leave, by the rules of the web.
 */
final readonly class LeaveRequestSync implements SyncHandler
{
    public function __construct(private SaveLeave $leaves) {}

    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = Leave::query()->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->user_id === $context->rep->id
                ? SyncOutcome::duplicate($existing->id)
                : SyncRules::refuse('client_uuid');
        }

        $data = SyncRules::check($record, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $leave = $this->leaves->create($context->rep, [
            'from' => $data['from'],
            'to' => $data['to'],
            'reason' => $data['reason'] ?? null,
        ], $record['client_uuid']);

        return SyncOutcome::created($leave->id);
    }
}
