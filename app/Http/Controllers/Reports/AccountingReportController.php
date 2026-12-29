<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\MonthReportRequest;
use App\Models\User;
use App\Support\Reports\AttendanceReport;
use App\Support\Reports\DeductionsReport;
use App\Support\Reports\ReportFile;
use App\Support\Reports\ReportResult;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The monthly reports of Accounting: provisional until the month is closed.
 */
class AccountingReportController extends Controller
{
    public function __construct(private readonly ReportFile $file) {}

    public function attendance(MonthReportRequest $request, AttendanceReport $report, #[CurrentUser] User $viewer): Response
    {
        return $this->respond($request, $report->run($viewer, $request->month()));
    }

    public function deductions(MonthReportRequest $request, DeductionsReport $report): Response
    {
        return $this->respond($request, $report->run($request->month()));
    }

    private function respond(MonthReportRequest $request, ReportResult $result): Response
    {
        if ($request->validated('format') !== 'xlsx') {
            return new JsonResponse(['data' => $result->toArray()]);
        }

        $state = $result->isFinal === true ? 'final' : 'provisional';

        return $this->file->download($result, "{$result->key}-{$request->month()}-{$state}", 'xlsx');
    }
}
