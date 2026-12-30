<?php

namespace App\Http\Resources;

use App\Models\Deduction;
use App\Models\EmploymentContract;
use App\Models\MonthClosing;
use App\Models\MonthlyScore;
use App\Models\Task;
use App\Models\User;
use App\Support\Scoring\MonthScores;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * The contract's `Profile`.
 *
 * @mixin User
 */
class ProfileResource extends JsonResource
{
    /**
     * @param  ?EmploymentContract  $contract  Only for a viewer who may see it. Its owner never does here.
     */
    public function __construct(User $user, private readonly ?EmploymentContract $contract = null)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('roles');

        return [
            'user' => new UserResource($this->resource),
            'job_description' => $this->roles->first()?->job_description,
            'contract' => $this->contract === null ? null : new EmploymentContractResource($this->contract),
            'scores' => $this->scoresFor($request),
            'deductions' => DeductionResource::collection($this->deductionsFor($request)),
            'open_tasks' => Task::query()->open()->where('assignee_id', $this->id)->count(),
        ];
    }

    /**
     * Those of the last months, for the employee and whoever may see them in
     * `GET /scores`.
     *
     * @return list<array<string, mixed>>
     */
    private function scoresFor(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $scores = app(MonthScores::class);

        if (! $scores->areVisible($viewer, $this->resource)) {
            return [];
        }

        return array_values($scores->historyOf($this->resource)->map(fn (MonthlyScore $score): array => [
            'month' => $score->month,
            'total' => $score->total === null ? null : (float) $score->total,
            'status' => $score->status,
            'kpis' => array_map(fn (array $kpi): array => Arr::only($kpi, ['key', 'label', 'weight', 'score']), $score->kpis ?? []),
        ])->all());
    }

    /**
     * Those of the last closed month and of every month since, for the employee
     * and holders of `deductions.view`.
     *
     * @return Collection<int, Deduction>
     */
    private function deductionsFor(Request $request): Collection
    {
        /** @var User $viewer */
        $viewer = $request->user();

        if (! $viewer->is($this->resource) && ! $viewer->checkPermissionTo(Deduction::VIEW)) {
            return new Collection;
        }

        return Deduction::query()
            ->whereBelongsTo($this->resource)
            ->where('month', '>=', MonthClosing::lastClosed() ?? '')
            ->with(Deduction::RELATIONS)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }
}
