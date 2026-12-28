<?php

namespace App\Http\Resources;

use App\Models\EmploymentContract;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            // Scores, deductions and tasks have no tables yet.
            'scores' => [],
            'deductions' => [],
            'open_tasks' => 0,
        ];
    }
}
