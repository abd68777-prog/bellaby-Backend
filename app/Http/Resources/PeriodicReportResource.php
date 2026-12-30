<?php

namespace App\Http\Resources;

use App\Enums\Department;
use App\Enums\ReportStatus;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `PeriodicReport`. A list leaves its sections out. Needs
 * `PeriodicReport::RELATIONS` loaded.
 *
 * @mixin PeriodicReport
 */
class PeriodicReportResource extends JsonResource
{
    /**
     * @param  ?array<string, mixed>  $sections  From `ReportSections`, or from the version sent.
     */
    public function __construct(PeriodicReport $report, private readonly ?array $sections = null)
    {
        parent::__construct($report);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->header(),
            ...$this->sections ?? [],
            // Confirmed when it is sent, so not of what is still being written.
            'declaration_confirmed' => ! $this->isEditable(),
            ...self::outcomeOf($this->latestVersion, $this->department),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function header(): array
    {
        return [
            'id' => $this->id,
            'template_version' => $this->template_version,
            'department' => $this->department,
            'author' => new UserRefResource($this->author),
            'kind' => $this->kind,
            'is_mandatory' => $this->isMandatory(),
            'period_start' => $this->period_start->toDateString(),
            'period_end' => $this->period_end->toDateString(),
            'status' => $this->status,
            'deadline_at' => $this->deadline_at?->toIso8601ZuluString(),
            'first_submitted_at' => $this->first_submitted_at?->toIso8601ZuluString(),
            'on_time' => $this->deadline_at === null ? null : $this->first_submitted_at?->lessThanOrEqualTo($this->deadline_at),
            'current_version' => $this->current_version,
            'is_overdue' => $this->isEditable() && $this->deadline_at?->isPast() === true,
        ];
    }

    /**
     * What Monitoring said of a version, and what was decided. A report of
     * Monitoring is not reviewed.
     *
     * @return array{monitoring_review: ?array<string, mixed>, executive_decision: ?array<string, mixed>}
     */
    public static function outcomeOf(?PeriodicReportVersion $version, Department $department): array
    {
        return [
            'monitoring_review' => $version === null || $department === Department::Monitoring ? null : [
                'received_at' => $version->submitted_at->toIso8601ZuluString(),
                'is_complete' => $version->is_complete,
                'needs_verification' => $version->needs_verification,
                'notes' => $version->review_notes,
                'reviewed_by' => $version->reviewer === null ? null : new UserRefResource($version->reviewer),
                'reviewed_at' => $version->reviewed_at?->toIso8601ZuluString(),
            ],
            'executive_decision' => $version?->decider === null ? null : [
                'decision' => $version->decision,
                'notes' => $version->decision_notes,
                'required_action' => $version->required_action,
                'required_action_due' => $version->required_action_due?->toDateString(),
                'decided_by' => new UserRefResource($version->decider),
                'decided_at' => $version->decided_at?->toIso8601ZuluString(),
                'on_behalf_of' => $version->onBehalfOf === null ? null : new UserRefResource($version->onBehalfOf),
                'admin_decision' => $version->admin_decision,
            ],
        ];
    }

    /**
     * Where a version stands, or stood when the next one was sent.
     */
    public static function statusOf(PeriodicReportVersion $version, Department $department): ReportStatus
    {
        return match (true) {
            $version->decision !== null => $version->decision->approves() ? ReportStatus::Approved : ReportStatus::Returned,
            $version->reviewed_at !== null, $department === Department::Monitoring => ReportStatus::Reviewed,
            default => ReportStatus::Submitted,
        };
    }
}
