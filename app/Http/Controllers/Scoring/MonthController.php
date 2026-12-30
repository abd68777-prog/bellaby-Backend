<?php

namespace App\Http\Controllers\Scoring;

use App\Actions\ApproveMonthWinner;
use App\Enums\ErrorCode;
use App\Enums\MonthState;
use App\Enums\MonthWinnerKind;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scoring\ApproveMonthWinnerRequest;
use App\Http\Requests\Scoring\MonthRequest;
use App\Http\Resources\MonthWinnerResource;
use App\Http\Resources\UserRefResource;
use App\Models\ExpenseCategory;
use App\Models\MonthClosing;
use App\Models\MonthWinner;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\MonthStatus;
use App\Support\Expenses\MonthBudget;
use App\Support\Scoring\MonthNominees;
use App\Support\Scoring\MonthRoster;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * The closing of a month and the choice of its winners.
 */
class MonthController extends Controller
{
    public function closing(MonthRequest $request, MonthStatus $months, MonthRoster $roster, MonthBudget $budget, BusinessCalendar $calendar): JsonResponse
    {
        $month = $request->month();
        $status = $months->of($month);
        $fifthWorkDay = $months->fifthWorkDay($month);

        return new JsonResponse(['data' => [
            'month' => $month,
            'status' => $status,
            'fifth_work_day' => $fifthWorkDay,
            'missing_manual_ratings' => $status === MonthState::Closed ? [] : UserRefResource::collection($roster->missingRatings($month)),
            'missing_expenses' => $budget->missing($month)->map(fn (ExpenseCategory $category): array => ['category_id' => $category->id, 'name' => $category->name]),
            'closed_at' => MonthClosing::query()->where('month', $month)->first()?->closed_at,
            'fifth_work_day_passed' => $calendar->today() > $fifthWorkDay,
        ]]);
    }

    /**
     * The groups in their order, then the customer.
     */
    public function winners(MonthRequest $request, MonthNominees $nominees): JsonResponse
    {
        if (! MonthClosing::isClosed($request->month())) {
            throw new ApiException(ErrorCode::MonthNotClosed);
        }

        $winners = MonthWinner::query()->where('month', $request->month())->with('approver')->orderBy('id')->get();
        $nominations = $nominees->of($winners);

        return new JsonResponse(['data' => $winners->map(fn (MonthWinner $winner): MonthWinnerResource => new MonthWinnerResource($winner, $nominations[$winner->id]))]);
    }

    public function approve(ApproveMonthWinnerRequest $request, ApproveMonthWinner $approveMonthWinner, MonthNominees $nominees, #[CurrentUser] User $user): MonthWinnerResource
    {
        $winner = $approveMonthWinner->handle(
            $user,
            $request->month(),
            MonthWinnerKind::from($request->validated('kind')),
            $request->filled('group_id') ? $request->integer('group_id') : null,
            $request->integer('subject_id'),
            $request->validated('reason'),
        );

        return new MonthWinnerResource($winner, $nominees->of(new Collection([$winner]))[$winner->id]);
    }
}
