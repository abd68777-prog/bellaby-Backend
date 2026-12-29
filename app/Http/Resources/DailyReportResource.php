<?php

namespace App\Http\Resources;

use App\Enums\InterestLevel;
use App\Enums\ItemType;
use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use App\Models\DailyReport;
use App\Models\DailyReportNote;
use App\Models\Visit;
use App\Models\VisitItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The contract's `DailyReport`, without its visits. Needs
 * `DailyReport::RELATIONS` loaded. The figures are worked out from the visits of
 * the day, and none of them is kept.
 *
 * @mixin DailyReport
 */
class DailyReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $visits = $this->countedVisits();

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'rep' => new UserRefResource($this->session->rep),
            'work_date' => $this->session->work_date,
            'session_id' => $this->attendance_session_id,
            'basics' => $this->basics($visits),
            'summary' => $this->summary($visits),
            'top_result' => $this->top_result,
            'top_problem' => $this->top_problem,
            'next_day_plan' => $this->next_day_plan,
            'submitted_at_device' => $this->submitted_at_device->toIso8601ZuluString(),
            'received_at' => $this->received_at->toIso8601ZuluString(),
            'on_time' => $this->resource->isOnTime(),
            'rating' => self::rating($this->resource),
            'notes' => $this->notes->map(fn (DailyReportNote $note): array => [
                'id' => $note->id,
                'author' => new UserRefResource($note->author),
                'text' => $note->text,
                'created_at' => $note->created_at->toIso8601ZuluString(),
            ])->all(),
            'rating_due_at' => $this->rated_at === null ? $this->resource->ratingDeadline()->toIso8601ZuluString() : null,
        ];
    }

    /**
     * The contract's shape of a rating, or null before there is one.
     *
     * @return ?array<string, mixed>
     */
    public static function rating(DailyReport $report): ?array
    {
        if ($report->rated_at === null) {
            return null;
        }

        return [
            'score' => $report->rating_score,
            'comment' => $report->rating_comment,
            'rated_by' => new UserRefResource($report->rater),
            'rated_at' => $report->rated_at->toIso8601ZuluString(),
            'within_24_work_hours' => $report->rated_within_work_hours,
        ];
    }

    /**
     * The visits the report speaks of. One rejected before the report arrived
     * was not part of the day; one rejected later leaves the report as it was.
     *
     * @return Collection<int, Visit>
     */
    private function countedVisits(): Collection
    {
        return $this->session->visits->toBase()->reject(fn (Visit $visit): bool => $visit->verification_status === VisitVerification::Rejected
            && $visit->decided_at !== null
            && $visit->decided_at <= $this->received_at);
    }

    /**
     * Where the day was worked: where its visits were, or, on a day without
     * any, what the representative covers.
     *
     * @param  Collection<int, Visit>  $visits
     * @return array{governorate: string, region: string, planned_visits: int}
     */
    private function basics(Collection $visits): array
    {
        $governorates = $visits->map(fn (Visit $visit) => $visit->visitPoint->governorate)->unique('id');

        if ($governorates->isEmpty()) {
            $governorates = $this->session->rep->governorates->toBase();
        }

        return [
            'governorate' => $governorates->pluck('name')->unique()->implode('، '),
            'region' => $governorates->map(fn ($governorate): string => $governorate->region->name)->unique()->implode('، '),
            'planned_visits' => $this->session->planned_visits,
        ];
    }

    /**
     * @param  Collection<int, Visit>  $visits
     * @return array<string, mixed>
     */
    private function summary(Collection $visits): array
    {
        // What left the bag: an end the server made up moves nothing.
        $given = $visits
            ->filter(fn (Visit $visit): bool => $visit->ended_at !== null && $visit->end_source !== VisitEndSource::AutoServer)
            ->flatMap(fn (Visit $visit) => $visit->items);
        $quantity = fn (ItemType $type): int => (int) $given->filter(fn (VisitItem $line): bool => $line->item->type === $type)->sum('quantity');

        return [
            'visits_total' => $visits->count(),
            'met' => $visits->filter(fn (Visit $visit): bool => $visit->met === true)->count(),
            'not_met' => $visits->filter(fn (Visit $visit): bool => $visit->met === false)->count(),
            'not_met_reasons' => $visits
                ->filter(fn (Visit $visit): bool => $visit->notMetReason !== null)
                ->countBy(fn (Visit $visit): string => $visit->notMetReason->name)
                ->map(fn (int $count, string $reason): array => ['reason' => $reason, 'count' => $count])
                ->values()
                ->all(),
            'samples_distributed' => $quantity(ItemType::Sample),
            'promo_distributed' => $quantity(ItemType::Promo),
            'sales_opportunities' => $visits->filter(fn (Visit $visit): bool => in_array($visit->interest_level, [InterestLevel::High, InterestLevel::Medium], true))->count(),
        ];
    }
}
