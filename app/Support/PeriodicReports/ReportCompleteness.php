<?php

namespace App\Support\PeriodicReports;

use App\Models\PeriodicReport;

/**
 * What a report must have before it is sent.
 */
final readonly class ReportCompleteness
{
    /**
     * The fields without which a row says nothing, by section.
     */
    private const array REQUIRED = [
        'overdue_work' => ['reason', 'action', 'new_due'],
        'risks' => ['text', 'probability', 'impact'],
        'needs_from_departments' => ['to_department', 'description'],
        'team_evaluation' => ['quality', 'productivity', 'overall'],
        'next_period_plan' => ['title', 'responsible_id', 'due_date'],
    ];

    /**
     * @param  array<string, mixed>  $sections  From `ReportSections`, as they are sent to the client.
     * @return array<string, list<string>> The messages by field.
     */
    public function missingFrom(PeriodicReport $report, array $sections): array
    {
        $missing = [];
        $require = function (string $field, string $pattern, mixed $value) use (&$missing): void {
            if (blank($value)) {
                $missing[$field] = [__('validation.required', ['attribute' => __('validation.attributes')[$pattern]])];
            }
        };

        $require('executive_summary.summary', 'executive_summary.summary', $sections['executive_summary']['summary']);

        foreach ($sections['executive_summary']['failures'] as $index => $failure) {
            $require("executive_summary.failures.{$index}.reason", 'executive_summary.failures.*.reason', $failure['reason']);
        }

        foreach (self::REQUIRED as $section => $fields) {
            foreach ($sections[$section] ?? [] as $index => $row) {
                foreach ($fields as $field) {
                    $require("{$section}.{$index}.{$field}", "{$section}.*.{$field}", $row[$field]);
                }
            }
        }

        // The next month would have nothing to measure the department by.
        if ($report->setsPlan() && array_filter($sections['next_period_targets'], fn (array $target): bool => $target['target'] > 0) === []) {
            $missing['next_period_targets'] = [__('validation.report_targets_needed')];
        }

        return $missing;
    }
}
