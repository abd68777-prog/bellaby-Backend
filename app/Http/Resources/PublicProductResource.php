<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `PublicProduct`. Load `image` for a list.
 *
 * @mixin Item
 */
class PublicProductResource extends JsonResource
{
    /**
     * @return array<string, ?string>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->site_slug ?? '',
            'name' => $this->name,
            'description' => $this->site_description ?? '',
            'ingredients' => $this->site_ingredients,
            'age_range' => $this->site_age_range,
            'image_url' => $this->image?->url(),
        ];
    }
}
