<?php

namespace App\Support\Reports;

use App\Support\BusinessCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a report is limited to. An end of the period that is null is open.
 */
final readonly class ReportCriteria
{
    /**
     * @param  ?string  $from  Business date, Y-m-d.
     * @param  ?string  $to  Business date, Y-m-d, included.
     */
    public function __construct(
        public ?string $from,
        public ?string $to,
        public ?int $agentId = null,
        public ?int $repId = null,
        public ?int $governorateId = null,
    ) {}

    /**
     * Limits an instant to the period.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyPeriod(Builder $query, string $column): Builder
    {
        $calendar = app(BusinessCalendar::class);

        return $query
            ->when($this->from !== null, fn (Builder $query) => $query->where($column, '>=', $calendar->startOfDay((string) $this->from)))
            ->when($this->to !== null, fn (Builder $query) => $query->where($column, '<', $calendar->endOfDay((string) $this->to)));
    }

    public function periodLabel(): string
    {
        return ($this->from ?? '…').' — '.($this->to ?? '…');
    }
}
