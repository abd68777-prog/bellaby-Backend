<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\PlanVersionStatus;
use Database\Factories\MonthlyPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The targets of a department for a month: those of its approved monthly
 * report, and every approved revision since. The last one is in force.
 *
 * @property int $id
 * @property Department $department
 * @property string $month Y-m.
 * @property ?int $source_report_id
 * @property Collection<int, PlanVersion> $versions
 * @property PlanVersion $current
 * @property ?PlanVersion $pendingRevision
 */
#[Fillable(['department', 'month', 'source_report_id'])]
class MonthlyPlan extends Model
{
    /** @use HasFactory<MonthlyPlanFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\MonthlyPlanResource` reads.
     */
    public const array RELATIONS = [
        'versions.requester', 'versions.decider',
        'current.standingTargets.row' => PlanRow::RELATIONS,
        'pendingRevision.targets.row' => PlanRow::RELATIONS,
    ];

    public static function findFor(Department $department, string $month): ?self
    {
        return self::query()->where(['department' => $department, 'month' => $month])->first();
    }

    /**
     * Holders of `plans.approve` see every department's plan, those of
     * `plans.view` their own department's, and whoever has a department's board
     * the plan it shows.
     */
    public static function isVisibleTo(User $viewer, Department $department): bool
    {
        return $viewer->checkPermissionTo(PlanVersion::DECIDE)
            || self::mayRevise($viewer, $department)
            || match ($department) {
                Department::Sales => $viewer->checkPermissionTo('dashboard.sales_manager'),
                Department::ScientificOffice => $viewer->checkPermissionTo('dashboard.scientific_manager'),
                default => false,
            };
    }

    public static function mayRevise(User $user, Department $department): bool
    {
        return $user->department === $department && $user->checkPermissionTo('plans.view');
    }

    /**
     * Every version, the revisions that wait or were rejected included.
     *
     * @return HasMany<PlanVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PlanVersion::class)->orderBy('id');
    }

    /**
     * The version in force.
     *
     * @return HasOne<PlanVersion, $this>
     */
    public function current(): HasOne
    {
        return $this->hasOne(PlanVersion::class)->ofMany('version', 'max');
    }

    /**
     * @return HasOne<PlanVersion, $this>
     */
    public function pendingRevision(): HasOne
    {
        return $this->hasOne(PlanVersion::class)->where('status', PlanVersionStatus::Pending);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['department' => Department::class];
    }
}
