<?php

namespace App\Http\Resources;

use App\Models\SitePage;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `SitePage`.
 *
 * @mixin SitePage
 */
class SitePageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = Upload::query()->findMany($this->sectionImageIds())->keyBy('id');
        $sections = [];

        foreach ($this->sections as $index => $section) {
            $image = $images->get((string) $section['image_upload_id']);

            $sections[] = [
                'id' => $section['id'],
                'type' => $section['type'],
                'title' => $section['title'],
                'body' => $section['body'],
                'image' => $image === null ? null : new AttachmentResource($image),
                'button' => $section['button'],
                'items' => $section['items'],
                'order' => $index + 1,
            ];
        }

        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'sections' => $sections,
            'featured_item_ids' => $this->featuredItems->modelKeys(),
            'images' => AttachmentResource::collection($this->images),
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
        ];
    }
}
