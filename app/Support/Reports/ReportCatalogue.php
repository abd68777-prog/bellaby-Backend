<?php

namespace App\Support\Reports;

use App\Models\User;

/**
 * The reports there are.
 */
final readonly class ReportCatalogue
{
    /** @var list<Report> */
    private array $reports;

    public function __construct(
        AgentSalesReport $agentSales,
        ReceivablesReport $receivables,
        RepVisitsReport $repVisits,
        SampleDistributionReport $sampleDistribution,
    ) {
        $this->reports = [$agentSales, $receivables, $repVisits, $sampleDistribution];
    }

    public function find(string $key): ?Report
    {
        return array_find($this->reports, fn (Report $report): bool => $report->key() === $key);
    }

    /**
     * @return list<Report>
     */
    public function openTo(User $viewer): array
    {
        return array_values(array_filter($this->reports, fn (Report $report): bool => $viewer->hasAnyPermission($report->permissions())));
    }
}
