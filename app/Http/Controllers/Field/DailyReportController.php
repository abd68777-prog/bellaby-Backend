<?php

namespace App\Http\Controllers\Field;

use App\Actions\AddDailyReportNote;
use App\Actions\RateDailyReport;
use App\Enums\RatingScale;
use App\Http\Controllers\Controller;
use App\Http\Requests\DailyReports\ListDailyReportsRequest;
use App\Http\Requests\DailyReports\RateDailyReportRequest;
use App\Http\Requests\DailyReports\StoreDailyReportNoteRequest;
use App\Http\Resources\DailyReportDetailResource;
use App\Http\Resources\DailyReportResource;
use App\Models\DailyReport;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DailyReportController extends Controller
{
    public function index(ListDailyReportsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $query = DailyReport::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'daily_reports.attendance_session_id')
            ->select('daily_reports.*')
            ->visibleTo($viewer)
            ->with(DailyReport::RELATIONS);

        return DailyReportResource::collection($request->paginate($request->applyFilters($query)));
    }

    public function show(int $id, #[CurrentUser] User $viewer): DailyReportDetailResource
    {
        $report = $this->visible($id, $viewer)->load([...DailyReport::RELATIONS, 'session.visits.purpose', 'session.visits.outcome']);

        return new DailyReportDetailResource($report);
    }

    public function rate(RateDailyReportRequest $request, int $id, #[CurrentUser] User $viewer, RateDailyReport $rate): DailyReportResource
    {
        $data = $request->validated();
        $report = $rate->handle($viewer, $this->visible($id, $viewer), RatingScale::from($data['score']), $data['comment'] ?? null);

        return new DailyReportResource($report->load(DailyReport::RELATIONS));
    }

    public function addNote(StoreDailyReportNoteRequest $request, int $id, #[CurrentUser] User $viewer, AddDailyReportNote $add): JsonResponse
    {
        $report = $this->visible($id, $viewer);
        $add->handle($viewer, $report, $request->validated('text'));

        return (new DailyReportResource($report->load(DailyReport::RELATIONS)))->response()->setStatusCode(201);
    }

    private function visible(int $id, User $viewer): DailyReport
    {
        return DailyReport::query()->visibleTo($viewer)->findOrFail($id);
    }
}
