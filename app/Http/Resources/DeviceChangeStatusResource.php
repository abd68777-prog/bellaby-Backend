<?php

namespace App\Http\Resources;

use App\Models\DeviceChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DeviceChangeStatus`, as the waiting phone sees it.
 *
 * @mixin DeviceChangeRequest
 */
class DeviceChangeStatusResource extends JsonResource
{
    /**
     * @param  ?string  $token  The session, on the one answer that hands it over.
     */
    public function __construct(DeviceChangeRequest $changeRequest, private readonly ?string $token = null)
    {
        parent::__construct($changeRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->status,
            'requested_at' => $this->created_at,
            'decided_at' => $this->decided_at,
            'reason' => $this->reason,
            'token' => $this->token,
            'user' => $this->token === null ? null : new MeResource($this->user),
            // Whether an earlier answer did.
            'session_issued' => $this->token === null && $this->session_issued_at !== null,
        ];
    }
}
