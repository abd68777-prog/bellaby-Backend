<?php

namespace App\Support\Reports;

use App\Enums\ReportColumnType;

final readonly class ReportColumn
{
    public function __construct(
        public string $key,
        public string $label,
        public ReportColumnType $type = ReportColumnType::Text,
    ) {}
}
