<?php

namespace App\Models;

use App\Enums\MonthWinnerKind;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\MonthWinnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The employee of a month in one comparison group, or the customer of the
 * month. It waits, without a subject, until the executive approves one.
 *
 * @property int $id
 * @property string $month Y-m.
 * @property MonthWinnerKind $kind
 * @property ?int $comparison_group_id Null for the customer.
 * @property ?string $comparison_group_name
 * @property ?int $subject_id A user's id or a customer's, by the kind.
 * @property ?string $reason
 * @property ?int $approved_by
 * @property ?CarbonImmutable $approved_at
 * @property CarbonImmutable $created_at
 * @property ?User $approver
 */
#[Fillable(['month', 'kind', 'comparison_group_id', 'comparison_group_name', 'subject_id', 'reason', 'approved_by', 'approved_at'])]
class MonthWinner extends Model
{
    use Auditable;

    /** @use HasFactory<MonthWinnerFactory> */
    use HasFactory;

    /**
     * The permission that choosing one takes.
     */
    public const string APPROVE = 'month_winners.approve';

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['month', 'kind', 'comparison_group_id', 'subject_id', 'reason']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => MonthWinnerKind::class, 'approved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
