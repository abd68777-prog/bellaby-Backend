<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\FlagType;
use App\Enums\LeaveStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Delegation;
use App\Models\Flag;
use App\Models\Leave;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Asks for a leave, takes the request back, and decides on it. The web and the
 * app's sync both ask through here.
 */
final readonly class SaveLeave
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * It waits for the employee's manager. The executive without one has nobody
     * above: their leave is approved as it is made.
     *
     * @param  array{from: string, to: string, reason?: ?string}  $data  Of a valid shape.
     *
     * @throws ApiException When it starts before this month or overlaps another.
     * @throws ValidationException When a past day has no reason.
     */
    public function create(User $user, array $data, ?string $clientUuid = null): Leave
    {
        $today = $this->calendar->today();

        if ($data['from'] < substr($today, 0, 7).'-01') {
            throw ApiException::forField(ErrorCode::LeaveBeforeCurrentMonth, 'from');
        }

        if ($data['from'] < $today && blank($data['reason'] ?? null)) {
            throw ValidationException::withMessages(['reason' => __('validation.required', ['attribute' => __('validation.attributes.reason')])]);
        }

        return DB::transaction(function () use ($user, $data, $clientUuid): Leave {
            // One request at a time for a person, so two cannot take one day.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($this->overlaps($user, $data['from'], $data['to'])) {
                throw ApiException::forField(ErrorCode::LeaveOverlap, 'from');
            }

            $approver = $this->approverOf($user);

            $leave = Leave::query()->create([
                'client_uuid' => $clientUuid,
                'user_id' => $user->id,
                'approver_id' => ($approver ?? $user)->id,
                'from_date' => $data['from'],
                'to_date' => $data['to'],
                'reason' => $data['reason'] ?? null,
                'status' => $approver === null ? LeaveStatus::Approved : LeaveStatus::Pending,
                'decided_by' => $approver === null ? $user->id : null,
                'decided_at' => $approver === null ? now() : null,
                'created_at' => now(),
            ]);
            $leave->recordAudit(AuditAction::LeaveCreate, after: $leave->auditSnapshot());

            if ($approver !== null) {
                Notification::send(
                    $this->deciders($approver, $user),
                    (new UserNotification(NotificationType::LeaveRequested, $user->name, $leave->id))->afterCommit(),
                );
            }

            return $leave;
        });
    }

    /**
     * The employee takes back one that waits, or an approved one before it
     * begins. Those who approved it are told: they planned around it.
     *
     * @throws ApiException
     */
    public function cancel(Leave $leave): Leave
    {
        return DB::transaction(function () use ($leave): Leave {
            $leave = Leave::query()->lockForUpdate()->findOrFail($leave->id);

            $mayCancel = $leave->status === LeaveStatus::Pending
                || ($leave->status === LeaveStatus::Approved && $leave->from_date > $this->calendar->today());

            if (! $mayCancel) {
                throw new ApiException(ErrorCode::LeaveAlreadyDecided);
            }

            $wasApproved = $leave->status === LeaveStatus::Approved;
            $leave->audited(AuditAction::LeaveCancel, fn () => $leave->update(['status' => LeaveStatus::Cancelled, 'cancelled_at' => now()]));

            if ($wasApproved) {
                $this->tellApprovers($leave);
            }

            return $leave;
        });
    }

    /**
     * @param  Leave  $leave  One whose decision is the user's.
     * @param  array{decision: string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, or is the user's own.
     */
    public function decide(User $user, Leave $leave, array $data): Leave
    {
        return DB::transaction(function () use ($user, $leave, $data): Leave {
            $leave = Leave::query()->lockForUpdate()->findOrFail($leave->id);

            if ($leave->user_id === $user->id) {
                throw new ApiException(ErrorCode::SelfDecisionForbidden);
            }

            if ($leave->status !== LeaveStatus::Pending) {
                $this->refuseToDecide($leave);
            }

            $onBehalfOf = $this->actsFor($user, $leave);

            $leave->audited(AuditAction::LeaveDecide, fn () => $leave->update([
                'status' => $data['decision'] === 'APPROVED' ? LeaveStatus::Approved : LeaveStatus::Rejected,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_reason' => $data['reason'] ?? null,
                'on_behalf_of_id' => $onBehalfOf?->id,
            ]), $onBehalfOf);

            // Days already gone by were not missed after all.
            if ($data['decision'] === 'APPROVED') {
                Flag::autoClear(Flag::query()
                    ->where(['type' => FlagType::Attendance, 'subject_user_id' => $leave->user_id])
                    ->whereBetween('details->work_date', [$leave->from_date, $leave->to_date]));
            }

            $employee = $leave->employee;

            if (! $employee->isDeactivated()) {
                $employee->notify((new UserNotification(NotificationType::LeaveDecided, "{$leave->from_date} — {$leave->to_date}", $leave->id))->afterCommit());
            }

            return $leave;
        });
    }

    private function overlaps(User $user, string $from, string $to): bool
    {
        return Leave::query()
            ->where('user_id', $user->id)
            ->whereIn('status', Leave::STANDING)
            ->where('from_date', '<=', $to)
            ->where('to_date', '>=', $from)
            ->exists();
    }

    /**
     * The manager, if they can decide, otherwise the executive. Null when the
     * employee is the executive and has no such manager.
     *
     * @throws ValidationException When there is nobody to decide.
     */
    private function approverOf(User $user): ?User
    {
        $manager = $user->manager;

        if ($manager !== null && $manager->id !== $user->id && ! $manager->isDeactivated() && $manager->holdsPermissionTo(Leave::DECIDE)) {
            return $manager;
        }

        if ($user->hasRole(SystemRole::Executive)) {
            return null;
        }

        return User::role(SystemRole::Executive->value)->whereNull('deactivated_at')->orderBy('id')->first()
            ?? throw ValidationException::withMessages(['from' => __('validation.no_approver')]);
    }

    /**
     * Who is told of the request: the approver, and their delegate unless the
     * employee heads a department.
     *
     * @return Collection<int, User>
     */
    private function deciders(User $approver, User $employee): Collection
    {
        $deciders = collect([$approver]);

        if ($employee->is_department_head) {
            return $deciders;
        }

        $delegates = Delegation::query()->current()->where('delegator_id', $approver->id)->where('delegate_id', '!=', $employee->id)->with('delegate')->get();

        return $deciders->merge($delegates->map(fn (Delegation $delegation): User => $delegation->delegate)->reject(fn (User $delegate): bool => $delegate->isDeactivated()));
    }

    /**
     * The approver, and who decided in their place.
     */
    private function tellApprovers(Leave $leave): void
    {
        $told = collect([$leave->approver, $leave->decider])
            ->filter()
            ->unique('id')
            // The executive's own leave has nobody else behind it.
            ->reject(fn (User $user): bool => $user->id === $leave->user_id || $user->isDeactivated());

        Notification::send(
            $told,
            (new UserNotification(NotificationType::LeaveCancelled, "{$leave->employee->name}: {$leave->from_date} — {$leave->to_date}", $leave->id))->afterCommit(),
        );
    }

    /**
     * Whose delegation the user decides this leave by: the approver's, or the
     * executive's for one that fell to them. Null when it is the user's own duty.
     */
    private function actsFor(User $user, Leave $leave): ?User
    {
        if ($leave->approver_id === $user->id) {
            return null;
        }

        $delegator = $user->currentDelegation()?->delegator;

        return $delegator?->id === $leave->approver_id || ! $user->hasRole(SystemRole::Executive) ? $delegator : null;
    }

    /**
     * Another decision came first, or it was cancelled.
     */
    private function refuseToDecide(Leave $leave): never
    {
        if ($leave->status === LeaveStatus::Cancelled) {
            // Only its owner cancels.
            throw new ApiException(ErrorCode::InvalidStatus, details: [
                'current_status' => $leave->status,
                'changed_by' => new UserRefResource($leave->employee),
                'changed_at' => $leave->cancelled_at,
            ]);
        }

        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $leave->status,
            'decided_by' => $leave->decider === null ? null : new UserRefResource($leave->decider),
            'decided_at' => $leave->decided_at,
            'reason' => $leave->decision_reason,
            'on_behalf_of' => $leave->onBehalfOf === null ? null : new UserRefResource($leave->onBehalfOf),
        ]);
    }
}
