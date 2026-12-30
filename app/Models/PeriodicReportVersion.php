<?php

namespace App\Models;

use App\Enums\ExecReportDecision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A report as it was sent, with its figures of that moment, and what was said
 * and decided of it. Sending it again makes another.
 *
 * @phpstan-type Figures array{
 *     targets: list<array{row_id: int, target: float, actual: int|float|null}>,
 *     team: array<int, array{tasks: array{int, int}, commitment: array{int, int}}>,
 *     system_score: ?float,
 * }
 *
 * @property int $id
 * @property int $periodic_report_id
 * @property int $version
 * @property array<string, mixed> $snapshot The contract's `PeriodicReport`.
 * @property Figures $figures
 * @property int $submitted_by
 * @property CarbonImmutable $submitted_at
 * @property ?bool $is_complete
 * @property ?bool $needs_verification
 * @property ?string $review_notes
 * @property ?int $reviewed_by
 * @property ?CarbonImmutable $reviewed_at
 * @property ?ExecReportDecision $decision
 * @property ?string $decision_notes
 * @property ?string $required_action
 * @property ?CarbonImmutable $required_action_due
 * @property ?string $admin_decision
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?int $on_behalf_of_id
 * @property PeriodicReport $report
 * @property ?User $reviewer
 * @property ?User $decider
 * @property ?User $onBehalfOf
 */
#[Fillable([
    'periodic_report_id', 'version', 'snapshot', 'figures', 'submitted_by', 'submitted_at', 'is_complete', 'needs_verification', 'review_notes', 'reviewed_by', 'reviewed_at',
    'decision', 'decision_notes', 'required_action', 'required_action_due', 'admin_decision', 'decided_by', 'decided_at', 'on_behalf_of_id',
])]
class PeriodicReportVersion extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<PeriodicReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(PeriodicReport::class, 'periodic_report_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'figures' => 'array',
            'submitted_at' => 'immutable_datetime',
            'is_complete' => 'boolean',
            'needs_verification' => 'boolean',
            'reviewed_at' => 'immutable_datetime',
            'decision' => ExecReportDecision::class,
            'required_action_due' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
