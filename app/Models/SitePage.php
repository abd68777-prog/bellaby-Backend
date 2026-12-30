<?php

namespace App\Models;

use App\Enums\SitePageSlug;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A page of the public website. The migration creates them all.
 *
 * @phpstan-type Section array{
 *     id: string,
 *     type: string,
 *     title: ?string,
 *     body: ?string,
 *     image_upload_id: ?string,
 *     button: ?array{label: string, href: string},
 *     items: list<array{label: string, value: string}>,
 * }
 *
 * @property int $id
 * @property SitePageSlug $slug
 * @property string $title
 * @property list<Section> $sections In the order they are shown.
 * @property ?string $seo_title
 * @property ?string $seo_description
 * @property ?int $updated_by
 * @property CarbonImmutable $updated_at
 * @property Collection<int, Upload> $images
 * @property Collection<int, Item> $featuredItems
 */
#[Fillable(['title', 'sections', 'seo_title', 'seo_description', 'updated_by', 'updated_at'])]
class SitePage extends Model
{
    use Auditable;
    use ForbidsDeletion;

    public $timestamps = false;

    public static function of(SitePageSlug $slug): self
    {
        return self::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * @return BelongsToMany<Upload, $this>
     */
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'site_page_images')->orderBy('site_page_images.position');
    }

    /**
     * Chosen while they were on the website. One may have left it since.
     *
     * @return BelongsToMany<Item, $this>
     */
    public function featuredItems(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'site_page_items')->orderBy('site_page_items.position');
    }

    /**
     * @return list<string>
     */
    public function sectionImageIds(): array
    {
        return array_values(array_unique(array_filter(array_column($this->sections, 'image_upload_id'))));
    }

    /**
     * All of it is public.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['title', 'sections', 'seo_title', 'seo_description']),
            'image_upload_ids' => $this->images()->pluck('uploads.id')->all(),
            'featured_item_ids' => $this->featuredItems()->pluck('items.id')->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slug' => SitePageSlug::class,
            'sections' => 'array',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
