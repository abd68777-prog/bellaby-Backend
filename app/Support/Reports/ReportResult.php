<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

/**
 * A report that was run: the contract's `ReportResult`.
 */
final readonly class ReportResult
{
    public CarbonImmutable $generatedAt;

    /**
     * @param  string  $period  For the head of a file.
     * @param  list<ReportColumn>  $columns
     * @param  list<array<string, mixed>>  $rows  By the columns' keys. Other keys start with `_` and stay out of files.
     * @param  array<string, mixed>  $totals  By the keys of the columns that can be added.
     * @param  ?bool  $isFinal  Null when no month's closing makes it final.
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $period,
        public array $columns,
        public array $rows,
        public array $totals,
        public ?bool $isFinal = null,
    ) {
        $this->generatedAt = CarbonImmutable::now();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'is_final' => $this->isFinal,
            'generated_at' => $this->generatedAt->toIso8601ZuluString(),
            'columns' => array_map(fn (ReportColumn $column): array => (array) $column, $this->columns),
            'rows' => $this->rows,
            'totals' => (object) $this->totals,
        ];
    }
}
