<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DeactivationPreview`: what still depends on an account.
 *
 * @mixin User
 */
class DeactivationPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $device = $this->currentDevice;

        return [
            // Stock, tasks, requests and deliveries have no tables yet.
            'balance' => [],
            'last_sync_at' => $device?->last_sync_at,
            'open_tasks_assigned_to' => 0,
            'open_tasks_assigned_by' => 0,
            'open_requests' => 0,
            'unpaid_deliveries_value' => null,
            'pending_documents' => [],
            'outcome' => $device === null ? [] : [
                ['what' => 'الجهاز المربوط: '.($device->name ?? $device->identifier), 'goes_to' => 'يُفك ربطه وتنتهي جلسته'],
            ],
        ];
    }
}
