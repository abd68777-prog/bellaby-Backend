<?php

namespace App\Http\Controllers\Scoring;

use App\Actions\SaveManualRating;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scoring\ListScoresRequest;
use App\Http\Requests\Scoring\SaveManualRatingRequest;
use App\Http\Resources\MonthlyScoreResource;
use App\Models\User;
use App\Support\Scoring\MonthScores;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScoreController extends Controller
{
    public function index(ListScoresRequest $request, MonthScores $scores, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        return MonthlyScoreResource::collection($request->applyFilters($scores->visibleTo($viewer, $scores->of($request->month()))));
    }

    /**
     * Rates an employee by hand and answers with the score it makes.
     */
    public function rate(SaveManualRatingRequest $request, SaveManualRating $saveManualRating, MonthScores $scores, #[CurrentUser] User $user): JsonResponse
    {
        $rating = $saveManualRating->handle($user, $request->integer('user_id'), $request->month(), $request->score(), $request->validated('note'));

        return (new MonthlyScoreResource($scores->of($rating->month)->where('user_id', $rating->user_id)->sole()))->response()->setStatusCode(200);
    }
}
