<?php

namespace App\Http\Resources;

use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Upload`.
 *
 * @mixin Upload
 */
class UploadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'upload_id' => $this->id,
            'url' => $this->url(),
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
        ];
    }
}
