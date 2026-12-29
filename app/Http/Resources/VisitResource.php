<?php

namespace App\Http\Resources;

use App\Enums\ItemType;
use App\Enums\UserType;
use App\Models\Flag;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Visit`. Needs `Visit::RELATIONS` loaded.
 *
 * @mixin Visit
 */
class VisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $entry = fn (mixed $entry): ?ListEntryResource => $entry === null ? null : new ListEntryResource($entry);

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'rep' => new UserRefResource($this->rep),
            'session_id' => $this->attendance_session_id,
            'visit_point' => [
                'id' => $this->visitPoint->id,
                'name' => $this->visitPoint->name,
                'type' => $this->visitPoint->type->name,
                'specialty' => $this->visitPoint->specialty?->name,
                'status' => $this->visitPoint->status,
            ],
            'status' => $this->resource->status(),
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'start_location' => ['lat' => $this->start_lat, 'lng' => $this->start_lng, 'accuracy_m' => $this->start_accuracy_m, 'is_mock' => $this->start_is_mock],
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'end_location' => $this->end_lat === null ? null : ['lat' => $this->end_lat, 'lng' => $this->end_lng, 'accuracy_m' => $this->end_accuracy_m, 'is_mock' => (bool) $this->end_is_mock],
            'end_source' => $this->end_source,
            'duration_minutes' => $this->resource->durationMinutes(),
            'distance_m' => $this->distance_m,
            'range_m_used' => $this->range_m_used,
            'met' => (bool) $this->met,
            'not_met_reason' => $entry($this->notMetReason),
            'met_person' => $this->met_person,
            'purpose' => $entry($this->purpose),
            'discussed_items' => ItemRefResource::collection($this->discussedItems),
            'interest_level' => $this->interest_level,
            'samples' => $this->given(ItemType::Sample, $viewer),
            'promo_materials' => $this->given(ItemType::Promo, $viewer),
            'outcome' => $entry($this->outcome),
            'custom_outcome' => $this->custom_outcome,
            'objections' => $this->objections,
            'follow_up_date' => $this->follow_up_date,
            'next_action' => $this->next_action,
            'notes' => $this->notes,
            'photo_status' => $this->photo_status,
            'photos' => AttachmentResource::collection($this->photos->where('user_id', $this->rep_id)->values()),
            'verification_status' => $this->verification_status,
            // The representative is told where the visit stands, not what was
            // noticed about it.
            'flags' => $viewer->type === UserType::Rep ? [] : $this->flags->map(fn (Flag $flag): FlagResource => new FlagResource($flag, $this->flagRef()))->all(),
            'received_at' => $this->received_at?->toIso8601ZuluString(),
            'decided_by' => $this->decider === null ? null : new UserRefResource($this->decider),
            'decision_reason' => $this->decision_reason,
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            // Deciding on visits is not delegated.
            'decision_on_behalf_of' => null,
        ];
    }

    /**
     * What was handed out of one kind. Costs are only for those who manage
     * items or budgets.
     *
     * @return list<array<string, mixed>>
     */
    private function given(ItemType $type, User $viewer): array
    {
        $seesCosts = self::seesCosts($viewer);

        return $this->items
            ->filter(fn (VisitItem $line): bool => $line->item->type === $type)
            ->map(fn (VisitItem $line): array => [
                'item' => new ItemRefResource($line->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
                ...($seesCosts ? ['unit_cost' => $line->unit_cost] : []),
                'after_suspension' => (bool) $line->after_suspension,
            ])
            ->values()
            ->all();
    }

    /**
     * Asked once for the whole list, as a check may look for a delegation. It
     * is static so that the answer is shared by the resources.
     */
    private static function seesCosts(User $viewer): bool
    {
        return once(fn (): bool => ItemResource::seesUnitCosts($viewer));
    }

    /**
     * How a flag about the visit names it.
     *
     * @return array{title: string, owner: UserRefResource, occurred_at: string, fields: list<array{label: string, value: string}>}
     */
    private function flagRef(): array
    {
        return [
            'title' => $this->resource->flagTitle(),
            'owner' => new UserRefResource($this->rep),
            'occurred_at' => $this->started_at->toIso8601ZuluString(),
            'fields' => [],
        ];
    }
}
