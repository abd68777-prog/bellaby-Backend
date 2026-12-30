<?php

namespace App\Http\Resources;

use App\Models\Deduction;
use App\Models\Task;
use App\Models\TaskReassignment;
use App\Models\TaskResolution;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Task`. Needs `Task::RELATIONS` loaded for a list.
 *
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority,
            'source' => $this->source,
            'status' => $this->status,
            'is_overdue' => $this->isOverdue(),
            'assigned_by' => new UserRefResource($this->assigner),
            'assignee' => new UserRefResource($this->assignee),
            'due_at' => $this->due_at->toIso8601ZuluString(),
            'attachments' => AttachmentResource::collection($this->attachments),
            'department_request_id' => $this->department_request_id,
            'periodic_report_id' => $this->periodic_report_id,
            'submissions' => TaskSubmissionResource::collection($this->submissions),
            'on_time' => $this->wasOnTime(),
            'resolution' => $this->resolution === null ? null : $this->resolutionFor($viewer, $this->resolution),
            'reassignments' => $this->reassignments->map(fn (TaskReassignment $reassignment): array => [
                'from' => new UserRefResource($reassignment->from),
                'to' => new UserRefResource($reassignment->to),
                'reason' => $reassignment->reason,
                'by' => new UserRefResource($reassignment->reassigner),
                'at' => $reassignment->created_at->toIso8601ZuluString(),
            ])->all(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'department_request' => $this->departmentRequest?->only(['id', 'description', 'from_department']),
        ];
    }

    /**
     * The assigner and Monitoring read the decision, but not what was deducted.
     *
     * @return array<string, mixed>
     */
    private function resolutionFor(User $viewer, TaskResolution $resolution): array
    {
        $deduction = $resolution->deduction;

        if ($deduction !== null && $deduction->user_id !== $viewer->id && ! self::maySeeDeductions($viewer)) {
            $deduction = null;
        }

        return [
            'reason' => $resolution->reason,
            'by' => new UserRefResource($resolution->decider),
            'at' => $resolution->created_at->toIso8601ZuluString(),
            'deduction_id' => $deduction?->id,
            'on_behalf_of' => $resolution->onBehalfOf === null ? null : new UserRefResource($resolution->onBehalfOf),
            'action' => $resolution->action,
            'deduction' => $deduction?->only(['id', 'amount']),
        ];
    }

    /**
     * Asked once, not for each row.
     */
    private static function maySeeDeductions(User $viewer): bool
    {
        return once(fn (): bool => $viewer->checkPermissionTo(Deduction::VIEW));
    }
}
