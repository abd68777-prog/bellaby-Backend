<?php

namespace App\Http\Resources;

use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `LegalDocument`. Needs `withStatus`, and
 * `LegalDocument::RELATIONS` loaded.
 *
 * @mixin LegalDocument
 */
class LegalDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'parties' => $this->parties,
            'version' => $this->version,
            'versions' => $this->versions->map(fn (LegalDocumentVersion $version): array => [
                'version' => $version->version,
                'reason' => $version->reason,
                'file' => new AttachmentResource($version->file),
                'created_at' => $version->created_at->toIso8601ZuluString(),
                'by' => new UserRefResource($version->creator),
                'kind' => $version->kind,
            ])->all(),
            'starts_on' => $this->starts_on?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'alert_days' => $this->effective_alert_days,
            'status' => $this->status,
            'intentional_expiry_reason' => $this->intentional_expiry_reason,
        ];
    }
}
