<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Profile`, as its owner sees it.
 *
 * @mixin User
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('roles');

        return [
            'user' => new UserResource($this->resource),
            'job_description' => $this->roles->first()?->job_description,
            // Never shown to its owner, whatever they may see of others.
            'contract' => null,
            // Scores, deductions and tasks have no tables yet.
            'scores' => [],
            'deductions' => [],
            'open_tasks' => 0,
        ];
    }
}
