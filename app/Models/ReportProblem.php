<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A problem that a report names. It is in every later report of the same
 * department or supervisor until one closes it.
 *
 * @property int $id
 * @property int $origin_report_id
 * @property string $text
 * @property ?int $closed_in_report_id
 * @property PeriodicReport $origin
 */
#[Fillable(['origin_report_id', 'text', 'closed_in_report_id'])]
class ReportProblem extends Model
{
    /**
     * Those open, those it names and those it closed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOf(Builder $query, PeriodicReport $report): void
    {
        $query
            ->whereHas('origin', fn (Builder $reports) => $reports->alongside($report))
            ->where(fn (Builder $any) => $any
                ->whereNull('closed_in_report_id')
                ->orWhere('closed_in_report_id', $report->id)
                ->orWhere('origin_report_id', $report->id))
            ->orderBy('id');
    }

    /**
     * @return BelongsTo<PeriodicReport, $this>
     */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(PeriodicReport::class, 'origin_report_id');
    }
}
