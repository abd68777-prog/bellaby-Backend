<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveComparisonGroups;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ListComparisonGroupsRequest;
use App\Http\Requests\Settings\UpdateComparisonGroupsRequest;
use App\Http\Resources\ComparisonGroupResource;
use App\Models\ComparisonGroupSet;
use App\Support\BusinessCalendar;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ComparisonGroupController extends Controller
{
    public function index(ListComparisonGroupsRequest $request, BusinessCalendar $calendar): AnonymousResourceCollection
    {
        return $this->groupsOf(ComparisonGroupSet::inForce($request->validated('month') ?? $calendar->currentMonth()));
    }

    public function update(UpdateComparisonGroupsRequest $request, SaveComparisonGroups $saveComparisonGroups): AnonymousResourceCollection
    {
        return $this->groupsOf($saveComparisonGroups->handle($request->validated('effective_month'), $request->validated('groups')));
    }

    private function groupsOf(?ComparisonGroupSet $set): AnonymousResourceCollection
    {
        $set?->versions->each->setRelation('set', $set);

        return ComparisonGroupResource::collection($set->versions ?? []);
    }
}
