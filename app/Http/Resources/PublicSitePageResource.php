<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The contract's `PublicSitePage`: the page with its products in place of their
 * numbers. Load `featuredItems` with those on the website alone.
 */
class PublicSitePageResource extends SitePageResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...Arr::except(parent::toArray($request), 'featured_item_ids'),
            'featured_products' => PublicProductResource::collection($this->featuredItems),
        ];
    }
}
