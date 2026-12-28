<?php

namespace App\Http\Resources;

use App\Models\EmploymentContract;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `contract` of the contract's `Profile`.
 *
 * @mixin EmploymentContract
 */
class EmploymentContractResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'file' => $this->file === null ? null : new AttachmentResource($this->file),
            'starts_on' => $this->starts_on?->format('Y-m-d'),
            'ends_on' => $this->ends_on?->format('Y-m-d'),
            'salary' => $this->salary,
        ];
    }
}
