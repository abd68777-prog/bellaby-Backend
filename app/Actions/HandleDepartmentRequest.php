<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeptRequestStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Models\DepartmentRequest;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\PeriodicReports\ReportAuthors;
use Illuminate\Support\Facades\DB;

/**
 * What the head of the department asked does with a request. Every step locks
 * it first, so that two requests cannot both take it.
 */
final readonly class HandleDepartmentRequest
{
    public function __construct(private ReportAuthors $authors) {}

    /**
     * @param  array{decision: string, reply?: ?string}  $data  Validated.
     *
     * @throws ApiException
     */
    public function decide(User $user, DepartmentRequest $request, array $data): DepartmentRequest
    {
        return DB::transaction(function () use ($user, $request, $data): DepartmentRequest {
            $request = $this->lock($user, $request, DeptRequestStatus::Open);
            $isAccepted = $data['decision'] === 'ACCEPTED';
            $reply = $data['reply'] ?? null;

            $request->audited(AuditAction::DepartmentRequestDecide, fn () => $request->update([
                'status' => $isAccepted ? DeptRequestStatus::InProgress : DeptRequestStatus::Rejected,
                'handled_by' => $user->id,
                'reply' => $reply,
                'reject_reason' => $isAccepted ? null : $reply,
                'decided_at' => now(),
            ]));
            $this->tellWhoAsked($request, $isAccepted ? 'قُبل' : 'رُفض');

            return $request;
        });
    }

    /**
     * @throws ApiException When some of the work given for it is not finished.
     */
    public function complete(User $user, DepartmentRequest $request, ?string $note): DepartmentRequest
    {
        return DB::transaction(function () use ($user, $request, $note): DepartmentRequest {
            $request = $this->lock($user, $request, DeptRequestStatus::InProgress);

            if ($request->tasks()->open()->exists()) {
                throw new ApiException(ErrorCode::LinkedTasksOpen);
            }

            $request->audited(AuditAction::DepartmentRequestComplete, fn () => $request->update([
                'status' => DeptRequestStatus::Done,
                'handled_by' => $user->id,
                'completion_note' => $note,
                'completed_at' => now(),
            ]));
            $this->tellWhoAsked($request, 'أُنجز');

            return $request;
        });
    }

    /**
     * @throws ApiException
     */
    private function lock(User $user, DepartmentRequest $request, DeptRequestStatus $expected): DepartmentRequest
    {
        $request = DepartmentRequest::query()->lockForUpdate()->findOrFail($request->id);

        if (! $request->isAnsweredBy($user)) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        if ($request->status !== $expected) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }

        return $request;
    }

    private function tellWhoAsked(DepartmentRequest $request, string $outcome): void
    {
        $this->authors->headOf($request->from_department)
            ?->notify((new UserNotification(NotificationType::DepartmentRequestDecided, "{$outcome} · {$request->to_department->label()}: {$request->description}", $request->id))->afterCommit());
    }
}
