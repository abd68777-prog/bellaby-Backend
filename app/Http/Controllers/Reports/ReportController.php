<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\RunReportRequest;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Reports\Report;
use App\Support\Reports\ReportCatalogue;
use App\Support\Reports\ReportFile;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    /**
     * The reports the viewer may run.
     */
    public function index(ReportCatalogue $reports, #[CurrentUser] User $viewer): JsonResponse
    {
        return new JsonResponse(['data' => array_map(
            fn (Report $report): array => ['key' => $report->key(), 'title' => $report->title(), 'filters' => $report->filters()],
            $reports->openTo($viewer),
        )]);
    }

    public function show(RunReportRequest $request, ReportFile $file, BusinessCalendar $calendar, #[CurrentUser] User $viewer): Response
    {
        $result = $request->report()->run($viewer, $request->criteria());
        $format = $request->validated('format') ?? 'json';

        if ($format === 'json') {
            return new JsonResponse(['data' => $result->toArray()]);
        }

        return $file->download($result, $result->key.'-'.str_replace('-', '', $calendar->today()), $format);
    }
}
