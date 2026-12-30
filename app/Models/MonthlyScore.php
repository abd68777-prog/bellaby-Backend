<?php

namespace App\Models;

use App\Enums\ScoreStatus;
use App\Enums\SystemRole;
use Database\Factories\MonthlyScoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an employee scored in a month. Until the month is closed the figures are
 * worked out each time by `App\Support\Scoring\MonthScores`; the row only keeps
 * who is rated, and by which role.
 *
 * @phpstan-type KpiRow array{key: string, label: string, weight: int, raw_value: ?float, score: ?float, unit: string}
 *
 * @property int $id
 * @property int $user_id
 * @property string $month Y-m.
 * @property SystemRole $role_key
 * @property ScoreStatus $status
 * @property ?string $total With the agent's coefficient. Null when nothing could be measured.
 * @property ?list<KpiRow> $kpis
 * @property ?int $comparison_group_id
 * @property ?string $comparison_group_name
 * @property ?string $agent_coefficient
 * @property bool $has_deduction
 * @property bool $has_manual_item
 * @property ?int $rank
 * @property User $user
 * @property ?ManualRating $manualRating Set by `App\Support\Scoring\MonthScores`.
 */
#[Fillable(['user_id', 'month', 'role_key', 'status', 'total', 'kpis', 'comparison_group_id', 'comparison_group_name', 'agent_coefficient', 'has_deduction', 'has_manual_item', 'rank'])]
class MonthlyScore extends Model
{
    /** @use HasFactory<MonthlyScoreFactory> */
    use HasFactory;

    /**
     * Either shows everyone's. `attendance.view` shows the representatives of
     * one's scope.
     */
    public const array VIEW = ['scores.view', ManualRating::RATE];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'PROVISIONAL', 'has_deduction' => false];

    /**
     * Those the executive has not rated and must, before the month can close.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingRating(Builder $query): void
    {
        $query
            ->where('monthly_scores.status', ScoreStatus::Provisional)
            ->where('monthly_scores.has_manual_item', true)
            ->whereNotExists(ManualRating::query()
                ->whereColumn('manual_ratings.user_id', 'monthly_scores.user_id')
                ->whereColumn('manual_ratings.month', 'monthly_scores.month'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role_key' => SystemRole::class,
            'status' => ScoreStatus::class,
            'total' => 'decimal:2',
            'kpis' => 'array',
            'agent_coefficient' => 'decimal:2',
            'has_deduction' => 'boolean',
            'has_manual_item' => 'boolean',
        ];
    }
}
