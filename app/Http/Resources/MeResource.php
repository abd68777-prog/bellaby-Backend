<?php

namespace App\Http\Resources;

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
        return [
            ...UserResource::identity($this->resource),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            // Delegations have no table yet.
            'active_delegation' => null,
            'photo_url' => $this->photo?->url(),
            'granted_delegation' => null,
            'badges' => [
                'unread_notifications' => $this->unreadNotifications()->count(),
                'pending_decisions' => app(PendingDecisions::class)->countFor($this->resource),
                'sample_requests_new' => null,
            ],
        ];
    }
}
