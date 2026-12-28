<?php

namespace App\Http\Resources;

use App\Enums\SampleRequestStatus;
use App\Models\Delegation;
use App\Models\SampleRequest;
use App\Models\User;
use App\Support\PendingDecisions\PendingDecisions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Me`: the signed-in user.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $received = $this->resource->currentDelegation();
        // The current one, else the next to come.
        $granted = Delegation::query()->open()->where('delegator_id', $this->id)->with('delegate')->orderBy('starts_on')->first();

        return [
            ...UserResource::identity($this->resource),
            'permissions' => $this->resource->permissionKeys(),
            'active_delegation' => $received === null ? null : [
                'id' => $received->id,
                'from' => $received->starts_on->toDateString(),
                'to' => $received->ends_on->toDateString(),
                'delegator' => new UserRefResource($received->delegator),
            ],
            'photo_url' => $this->photo?->url(),
            'granted_delegation' => $granted === null ? null : [
                'id' => $granted->id,
                'delegate' => new UserRefResource($granted->delegate),
                'from' => $granted->starts_on->toDateString(),
                'to' => $granted->ends_on->toDateString(),
                'is_current' => $granted->isCurrent(),
            ],
            'badges' => [
                'unread_notifications' => $this->unreadNotifications()->count(),
                'pending_decisions' => app(PendingDecisions::class)->countFor($this->resource),
                'sample_requests_new' => $this->resource->can('transfers.create')
                    ? SampleRequest::query()->visibleTo($this->resource)->where('status', SampleRequestStatus::New)->count()
                    : null,
            ],
        ];
    }
}
