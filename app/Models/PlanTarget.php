<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The number a version of a plan sets for one of its rows.
 *
 * @property int $id
 * @property int $plan_version_id
 * @property int $plan_row_id
 * @property string $target
 * @property PlanRow $row
 */
#[Fillable(['plan_version_id', 'plan_row_id', 'target'])]
class PlanTarget extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<PlanRow, $this>
     */
    public function row(): BelongsTo
    {
        return $this->belongsTo(PlanRow::class, 'plan_row_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['target' => 'decimal:2'];
    }
}
