<?php

namespace App\Http\Resources;

use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Attachment`.
 *
 * @mixin Upload
 */
class AttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'upload_id' => $this->id,
            'url' => $this->url(),
            'name' => $this->name,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'thumbnail_url' => $this->thumbnailUrl(),
        ];
    }
}
