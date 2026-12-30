<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\DepartmentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one department asks of another in its periodic report. It is made when
 * the report is sent, and handled with BE-43.
 *
 * @property int $id
 * @property Department $from_department
 * @property Department $to_department
 * @property int $source_report_id
 * @property string $description
 * @property ?CarbonImmutable $due_date
 * @property DeptRequestStatus $status
 * @property ?int $handled_by
 * @property ?User $handler
 */
#[Fillable(['from_department', 'to_department', 'source_report_id', 'description', 'due_date', 'status', 'handled_by', 'decided_at', 'completed_at', 'reject_reason', 'completion_note'])]
class DepartmentRequest extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<DepartmentRequestFactory> */
    use HasFactory;

    /**
     * Those the other department has not finished with.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [DeptRequestStatus::Open, DeptRequestStatus::InProgress]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_department' => Department::class,
            'to_department' => Department::class,
            'due_date' => 'immutable_date',
            'status' => DeptRequestStatus::class,
            'decided_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
