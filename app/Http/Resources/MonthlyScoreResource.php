<?php

namespace App\Http\Resources;

use App\Enums\ScoreStatus;
use App\Models\MonthlyScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `MonthlyScore`.
 *
 * @mixin MonthlyScore
 */
class MonthlyScoreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rating = $this->manualRating;

        return [
            'user' => new UserRefResource($this->user),
            'role_key' => $this->role_key,
            'month' => $this->month,
            'status' => $this->status,
            'total' => $this->total === null ? null : (float) $this->total,
            'kpis' => $this->kpis ?? [],
            'manual_rating' => $rating === null ? null : [
                'score' => $rating->score,
                'rated_by' => new UserRefResource($rating->rater),
                'locked' => $this->status === ScoreStatus::Final,
                'note' => $rating->note,
                'rated_at' => $rating->rated_at,
            ],
            'comparison_group' => $this->comparison_group_id === null ? null : [
                'id' => $this->comparison_group_id,
                'name' => $this->comparison_group_name,
            ],
            'agent_coefficient_applied' => $this->agent_coefficient === null ? null : (float) $this->agent_coefficient,
            'has_deduction' => $this->has_deduction,
            'has_manual_item' => $this->has_manual_item,
            'rank' => $this->rank,
        ];
    }
}
