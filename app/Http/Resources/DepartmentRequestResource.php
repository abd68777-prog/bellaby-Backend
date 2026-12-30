<?php

namespace App\Http\Resources;

use App\Models\DepartmentRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DepartmentRequest`. Needs `handler` loaded and `tasks`
 * counted; a list leaves the tasks themselves out.
 *
 * @mixin DepartmentRequest
 */
class DepartmentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        // Whoever asked sees where it stands, not who works on it.
        $seesWork = $viewer->department === $this->to_department || DepartmentRequest::areAllSeenBy($viewer);

        return [
            'id' => $this->id,
            'from_department' => $this->from_department,
            'to_department' => $this->to_department,
            'source_report_id' => $this->source_report_id,
            'description' => $this->description,
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status,
            'is_overdue' => $this->isOverdue(),
            'reply' => $this->reply,
            'handled_by' => $this->handler === null ? null : new UserRefResource($this->handler),
            'linked_tasks_count' => $seesWork ? (int) $this->tasks_count : null,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'reject_reason' => $this->reject_reason,
            'completion_note' => $this->completion_note,
            'linked_tasks' => $this->when($seesWork && $this->relationLoaded('tasks'), fn (): array => $this->tasks->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
                'assignee' => new UserRefResource($task->assignee),
            ])->all()),
        ];
    }
}
