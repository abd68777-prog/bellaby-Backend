<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\ErrorCode;
use App\Enums\InvestigationStatus;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Flag;
use App\Models\Investigation;
use App\Models\InvestigationStage;
use App\Models\MonthClosing;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Takes a file from its opening to its end. Every step locks the file first, so
 * that two requests cannot both take it.
 */
final readonly class HandleInvestigation
{
    public function __construct(
        private SaveDeduction $deductions,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * @param  ?Flag  $flag  What it is opened from, if anything.
     *
     * @throws ValidationException When no file is opened about this person.
     */
    public function open(User $user, User $subject, string $title, ?string $description = null, ?Flag $flag = null): Investigation
    {
        $refusal = match (true) {
            $subject->is($user) => 'validation.investigation_of_oneself',
            // Whoever decides on the files would decide on their own.
            $subject->holdsPermissionTo(Investigation::DECIDE) => 'validation.investigation_of_decider',
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages([$flag === null ? 'subject_user_id' : 'decision' => __($refusal)]);
        }

        return DB::transaction(function () use ($user, $subject, $title, $description, $flag): Investigation {
            $investigation = Investigation::query()->create([
                'subject_user_id' => $subject->id,
                'opened_from_flag_id' => $flag?->id,
                'title' => $title,
                'description' => $description,
                'opened_by' => $user->id,
                'status_changed_by' => $user->id,
                'status_changed_at' => now(),
            ]);
            $investigation->recordAudit(AuditAction::InvestigationCreate, after: $investigation->auditSnapshot());

            return $investigation;
        });
    }

    /**
     * @param  array{stage: int|string, summary: string, attachments?: ?list<string>, fields?: ?array<string, mixed>}  $data  Validated.
     *
     * @throws ApiException When the file is at another stage.
     */
    public function completeStage(User $user, Investigation $investigation, array $data): Investigation
    {
        return DB::transaction(function () use ($user, $investigation, $data): Investigation {
            $investigation = $this->lock($investigation);
            $stage = (int) $data['stage'];

            if ($investigation->status !== InvestigationStatus::atStage($stage)) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => $investigation->status,
                    'changed_by' => new UserRefResource($investigation->statusChanger),
                    'changed_at' => $investigation->status_changed_at->toIso8601ZuluString(),
                ]);
            }

            $investigation->audited(AuditAction::InvestigationCompleteStage, function () use ($user, $investigation, $stage, $data): void {
                $this->record($user, $investigation, $stage, $data['summary'], $data['fields'] ?? null)
                    ->attachments()->sync($data['attachments'] ?? []);
                $this->move($user, $investigation, InvestigationStatus::atStage($stage + 1));
            });

            return $investigation;
        });
    }

    /**
     * @throws ApiException When it is up for the decision, or ended.
     */
    public function closeNoViolation(User $user, Investigation $investigation, string $reason): Investigation
    {
        return DB::transaction(function () use ($user, $investigation, $reason): Investigation {
            $investigation = $this->lock($investigation, ...InvestigationStatus::inProgress());

            $investigation->audited(
                AuditAction::InvestigationCloseNoViolation,
                fn () => $this->move($user, $investigation, InvestigationStatus::ClosedNoViolation, ['close_reason' => $reason]),
            );

            return $investigation;
        });
    }

    /**
     * Completes the last stage with the action that monitoring proposes.
     *
     * @param  array{classification: string, proposed_action: string}  $data  Validated.
     *
     * @throws ApiException When a stage before it is not completed.
     */
    public function submitForDecision(User $user, Investigation $investigation, array $data): Investigation
    {
        return DB::transaction(function () use ($user, $investigation, $data): Investigation {
            $investigation = $this->lock($investigation, InvestigationStatus::atStage(InvestigationStatus::LAST_STAGE));

            $investigation->audited(AuditAction::InvestigationSubmitForDecision, function () use ($user, $investigation, $data): void {
                $this->record($user, $investigation, InvestigationStatus::LAST_STAGE, $data['proposed_action']);
                $this->move($user, $investigation, InvestigationStatus::AwaitingDecision, $data);
            });

            // The number alone: the title may tell what the file is about.
            Notification::send(
                User::permission(Investigation::DECIDE)->whereNull('deactivated_at')->whereKeyNot($investigation->subject_user_id)->get(),
                (new UserNotification(NotificationType::InvestigationAwaitingDecision, "ملف رقم {$investigation->id}", $investigation->id))->afterCommit(),
            );

            return $investigation;
        });
    }

    /**
     * @param  array{text: string, deduction?: ?array{amount: string, reason: string}}  $data  Validated.
     *
     * @throws ApiException When it does not wait for a decision.
     * @throws ValidationException When nothing is deducted from such an account.
     */
    public function decide(User $user, Investigation $investigation, array $data): Investigation
    {
        return DB::transaction(function () use ($user, $investigation, $data): Investigation {
            $month = $this->calendar->currentMonth();
            $deduction = $data['deduction'] ?? null;

            // The month first, as everything that writes to one does.
            if ($deduction !== null) {
                MonthClosing::lock($month);
            }

            $investigation = $this->lock($investigation, InvestigationStatus::AwaitingDecision);

            if ($deduction !== null && $investigation->subject->agent_id !== null) {
                throw ValidationException::withMessages(['deduction' => __('validation.deduction_from_agent')]);
            }

            $investigation->audited(AuditAction::InvestigationDecide, fn () => $this->move($user, $investigation, InvestigationStatus::Decided, [
                'decision_text' => $data['text'],
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]));

            if ($deduction !== null) {
                $this->deductions->create($user, [
                    'user_id' => $investigation->subject_user_id,
                    'month' => $month,
                    'amount' => $deduction['amount'],
                    'source' => DeductionSource::Investigation,
                    'reason' => $deduction['reason'],
                    'investigation_id' => $investigation->id,
                ]);
            }

            return $investigation;
        });
    }

    /**
     * @throws ApiException When statuses are given and it has none of them.
     */
    private function lock(Investigation $investigation, InvestigationStatus ...$expected): Investigation
    {
        $investigation = Investigation::query()->lockForUpdate()->findOrFail($investigation->id);

        if ($expected !== [] && ! in_array($investigation->status, $expected, true)) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }

        return $investigation;
    }

    /**
     * @param  ?array<string, mixed>  $fields
     */
    private function record(User $user, Investigation $investigation, int $stage, string $summary, ?array $fields = null): InvestigationStage
    {
        return $investigation->stages()->create([
            'stage' => $stage,
            'summary' => $summary,
            'fields' => $fields,
            'done_by' => $user->id,
            'done_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes  What changes with the status.
     */
    private function move(User $user, Investigation $investigation, InvestigationStatus $status, array $attributes = []): void
    {
        $investigation->update([
            ...$attributes,
            'status' => $status,
            'status_changed_by' => $user->id,
            'status_changed_at' => now(),
        ]);
    }
}
