<?php

namespace App\Http\Controllers\Field;

use App\Auth\DataScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ListAttendanceRequest;
use App\Http\Resources\AbsenceResource;
use App\Http\Resources\AttendanceSessionResource;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\AttendanceRows;
use App\Support\BusinessCalendar;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceSessionController extends Controller
{
    public function index(ListAttendanceRequest $request, #[CurrentUser] User $viewer, AttendanceRows $attendance, BusinessCalendar $calendar): AnonymousResourceCollection
    {
        $sessions = AttendanceSession::query();
        DataScope::of($viewer)->limitByRep($sessions, 'attendance_sessions.rep_id');

        [$from, $to] = $request->period();
        $absences = $from !== null && $request->wantsAbsences()
            ? $attendance->absences($viewer, $from, $to ?? $calendar->today(), $request->integer('rep_id') ?: null, $request->integer('governorate_id') ?: null)
            : null;

        $rows = $attendance->paginate($request->applyFilters($sessions), $absences, $request->perPage())->appends($request->query());

        // Loaded for the rows of this page only.
        $shown = AttendanceSession::query()->with(AttendanceSession::RELATIONS)->findMany($rows->pluck('session_id')->filter())->keyBy('id');
        $absent = User::query()->findMany($rows->whereNull('session_id')->pluck('rep_id'))->keyBy('id');

        return JsonResource::collection($rows->through(fn (\stdClass $row): JsonResource => $row->session_id === null
            ? new AbsenceResource($absent->get($row->rep_id), $row->work_date)
            : new AttendanceSessionResource($shown->get($row->session_id))));
    }
}
