<?php

namespace App\Http\Requests\Website;

use App\Enums\ItemType;
use App\Enums\SitePageSlug;
use App\Enums\SiteSectionType;
use App\Enums\UploadPurpose;
use App\Models\Item;
use App\Models\SitePage;
use App\Models\Upload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The contract's `SitePageInput`: the whole page.
 */
class UpdateSitePageRequest extends FormRequest
{
    /**
     * Visitors follow it, so nothing that runs a script.
     */
    private const string HREF_PATTERN = '~^(https?://\S+|mailto:\S+|tel:\S+|/(?![/\\\\])\S*|#\S*)\z~iu';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'sections' => ['present', 'array', 'list', 'max:30'],
            'sections.*' => ['array'],
            'sections.*.id' => ['nullable', 'string', 'max:50', 'distinct:strict'],
            'sections.*.type' => ['required', Rule::enum(SiteSectionType::class)],
            'sections.*.title' => ['nullable', 'string', 'max:200'],
            'sections.*.body' => ['nullable', 'string', 'max:10000'],
            'sections.*.image' => ['nullable', 'array', 'required_array_keys:upload_id'],
            'sections.*.image.upload_id' => ['required_with:sections.*.image', 'uuid'],
            'sections.*.button' => ['nullable', 'array', 'required_array_keys:label,href'],
            'sections.*.button.label' => ['required_with:sections.*.button', 'string', 'max:100'],
            'sections.*.button.href' => ['required_with:sections.*.button', 'string', 'max:500', 'regex:'.self::HREF_PATTERN],
            'sections.*.items' => ['nullable', 'array', 'list', 'max:12'],
            'sections.*.items.*' => ['array'],
            'sections.*.items.*.label' => ['required', 'string', 'max:100'],
            'sections.*.items.*.value' => ['required', 'string', 'max:100'],
            'sections.*.order' => ['nullable', 'integer'],
            'featured_item_ids' => ['nullable', 'array', 'list', 'max:12'],
            'featured_item_ids.*' => ['integer', 'distinct'],
            'images' => ['nullable', 'array', 'list', 'max:20'],
            'images.*' => ['array'],
            'images.*.upload_id' => ['required', 'uuid', 'distinct'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'seo_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $page = SitePage::of(SitePageSlug::from((string) $this->route()?->originalParameter('slug')));
            $this->checkItems($validator);
            $this->checkImages($validator, $page);
            $this->checkFeatured($validator, $page);
        }];
    }

    private function checkItems(Validator $validator): void
    {
        foreach ($this->input('sections') as $index => $section) {
            if (($section['items'] ?? []) !== [] && $section['type'] !== SiteSectionType::Stats->value) {
                $validator->errors()->add("sections.{$index}.items", __('validation.site_items_of_stats'));
            }
        }
    }

    /**
     * Those the page has may be a colleague's. A new one is the user's own.
     */
    private function checkImages(Validator $validator, SitePage $page): void
    {
        $ids = [];

        foreach ($this->input('sections') as $index => $section) {
            $ids["sections.{$index}.image.upload_id"] = $section['image']['upload_id'] ?? null;
        }

        foreach ($this->input('images') ?? [] as $index => $image) {
            $ids["images.{$index}.upload_id"] = $image['upload_id'];
        }

        $ids = array_filter($ids);
        $usable = Upload::query()
            ->whereKey(array_values($ids))
            ->where(['purpose' => UploadPurpose::SiteImage, 'user_id' => $this->user()?->getAuthIdentifier()])
            ->pluck('id')
            ->merge($page->sectionImageIds())
            ->merge($page->images()->pluck('uploads.id'));

        foreach (array_diff($ids, $usable->all()) as $field => $id) {
            $validator->errors()->add($field, __('validation.site_image'));
        }
    }

    /**
     * One that left the website after it was chosen does not stop the save.
     */
    private function checkFeatured(Validator $validator, SitePage $page): void
    {
        $ids = $this->input('featured_item_ids') ?? [];
        $allowed = Item::query()
            ->whereKey($ids)
            ->where(['type' => ItemType::Product, 'is_active' => true, 'show_on_site' => true])
            ->pluck('id')
            ->merge($page->featuredItems()->pluck('items.id'))
            ->all();

        foreach ($ids as $index => $id) {
            if (! in_array((int) $id, $allowed, true)) {
                $validator->errors()->add("featured_item_ids.{$index}", __('validation.site_item_hidden'));
            }
        }
    }
}
