<?php

namespace App\Support\Reports;

use App\Models\User;

/**
 * A report of `GET /reports`.
 */
interface Report
{
    public function key(): string;

    public function title(): string;

    /**
     * The query parameters it takes.
     *
     * @return non-empty-list<string>
     */
    public function filters(): array;

    /**
     * Any one of these opens it.
     *
     * @return non-empty-list<string>
     */
    public function permissions(): array;

    /**
     * Over the part of the data the viewer may see.
     */
    public function run(User $viewer, ReportCriteria $criteria): ReportResult;
}
