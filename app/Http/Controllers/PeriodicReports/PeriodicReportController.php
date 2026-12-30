<?php

namespace App\Http\Controllers\PeriodicReports;

use App\Actions\SavePeriodicReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodicReports\DecidePeriodicReportRequest;
use App\Http\Requests\PeriodicReports\ListPeriodicReportsRequest;
use App\Http\Requests\PeriodicReports\ReviewPeriodicReportRequest;
use App\Http\Requests\PeriodicReports\StorePeriodicReportRequest;
use App\Http\Requests\PeriodicReports\SubmitPeriodicReportRequest;
use App\Http\Requests\PeriodicReports\UpdatePeriodicReportRequest;
use App\Http\Resources\PeriodicReportResource;
use App\Http\Resources\UserRefResource;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use App\Models\User;
use App\Support\PeriodicReports\ReportAuthors;
use App\Support\PeriodicReports\ReportSections;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PeriodicReportController extends Controller
{
    public function __construct(private readonly ReportSections $sections, private readonly ReportAuthors $authors) {}

    public function index(ListPeriodicReportsRequest $request): AnonymousResourceCollection
    {
        $reports = $request->paginate($request->applyFilters(PeriodicReport::query())->with(PeriodicReport::RELATIONS));

        return PeriodicReportResource::collection($reports->through(fn (PeriodicReport $report): PeriodicReportResource => new PeriodicReportResource($report)));
    }

    public function store(StorePeriodicReportRequest $request, SavePeriodicReport $reports, #[CurrentUser] User $user): JsonResponse
    {
        return $this->resource($reports->create($user, $request->validated()))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $user): PeriodicReportResource
    {
        return $this->resource($this->find($id, $user));
    }

    public function update(UpdatePeriodicReportRequest $request, SavePeriodicReport $reports, #[CurrentUser] User $user): PeriodicReportResource
    {
        return $this->resource($reports->update($user, $request->report(), $request->sections()));
    }

    public function submit(int $id, SubmitPeriodicReportRequest $request, SavePeriodicReport $reports, #[CurrentUser] User $user): PeriodicReportResource
    {
        return $this->resource($reports->submit($user, $this->find($id, $user), $request->boolean('declaration_confirmed')));
    }

    public function review(int $id, ReviewPeriodicReportRequest $request, SavePeriodicReport $reports, #[CurrentUser] User $user): PeriodicReportResource
    {
        return $this->resource($reports->review($user, $this->find($id, $user), $request->validated()));
    }

    public function decide(int $id, DecidePeriodicReportRequest $request, SavePeriodicReport $reports, #[CurrentUser] User $user): PeriodicReportResource
    {
        return $this->resource($reports->decide($user, $this->find($id, $user), $request->validated()));
    }

    /**
     * Each as it was sent, with what was said and decided of it since.
     */
    public function versions(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $report = $this->find($id, $user);
        $versions = $report->versions()->with(['reviewer', 'decider', 'onBehalfOf'])->get();

        return new JsonResponse(['data' => $versions->map(fn (PeriodicReportVersion $version): array => [
            'version' => $version->version,
            'snapshot' => [
                ...$version->snapshot,
                'status' => PeriodicReportResource::statusOf($version, $report->department),
                ...PeriodicReportResource::outcomeOf($version, $report->department),
            ],
            'submitted_at' => $version->submitted_at->toIso8601ZuluString(),
        ])]);
    }

    private function find(int $id, User $viewer): PeriodicReport
    {
        return PeriodicReport::query()->visibleTo($viewer)->findOrFail($id);
    }

    /**
     * What was sent is shown as it was sent, and a draft as it is now.
     */
    private function resource(PeriodicReport $report): PeriodicReportResource
    {
        $report = PeriodicReport::query()->with(PeriodicReport::RELATIONS)->findOrFail($report->id);
        $sections = $report->isEditable() || $report->latestVersion === null
            ? $this->sections->of($report)
            : array_intersect_key($report->latestVersion->snapshot, array_flip(ReportSections::NAMES));

        return new PeriodicReportResource($report, [
            ...$sections,
            'author_department_members' => UserRefResource::collection($this->authors->members($report)->whereNull('deactivated_at')->orderBy('name')->orderBy('id')->get()),
        ]);
    }
}
