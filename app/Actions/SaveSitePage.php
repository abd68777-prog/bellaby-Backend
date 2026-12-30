<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\SitePageSlug;
use App\Models\SitePage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replaces the content of a website page. Visitors see it at once.
 *
 * @phpstan-import-type Section from SitePage
 */
final readonly class SaveSitePage
{
    /**
     * What is left out is removed. Saving what the page has logs nothing.
     *
     * @param  array<string, mixed>  $data  Validated by `UpdateSitePageRequest`.
     */
    public function handle(User $user, SitePageSlug $slug, array $data): SitePage
    {
        return DB::transaction(function () use ($user, $slug, $data): SitePage {
            $page = SitePage::query()->where('slug', $slug)->lockForUpdate()->firstOrFail();
            $content = [
                'title' => $data['title'],
                'sections' => $this->sections($data['sections']),
                'seo_title' => $data['seo_title'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
            ];
            $imageIds = array_column($data['images'] ?? [], 'upload_id');
            $itemIds = array_map(intval(...), $data['featured_item_ids'] ?? []);

            $new = [...$content, 'image_upload_ids' => $imageIds, 'featured_item_ids' => $itemIds];

            // MySQL gives the keys of an object in an order of its own.
            if (self::sortKeys($page->auditSnapshot()) !== self::sortKeys($new)) {
                $page->audited(AuditAction::SitePageUpdate, function () use ($user, $page, $content, $imageIds, $itemIds): void {
                    $page->update([...$content, 'updated_by' => $user->id, 'updated_at' => now()]);
                    $page->images()->sync($this->positions($imageIds));
                    $page->featuredItems()->sync($this->positions($itemIds));
                });
            }

            return $page;
        });
    }

    /**
     * By `order`; one without it stays where it was sent.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<Section>
     */
    private function sections(array $sections): array
    {
        return array_values(collect($sections)
            ->sortBy(fn (array $section, int $index): int => (int) ($section['order'] ?? $index + 1))
            ->map(fn (array $section): array => [
                'id' => $section['id'] ?? (string) Str::uuid(),
                'type' => $section['type'],
                'title' => $section['title'] ?? null,
                'body' => $section['body'] ?? null,
                'image_upload_id' => $section['image']['upload_id'] ?? null,
                'button' => isset($section['button']) ? ['label' => $section['button']['label'], 'href' => $section['button']['href']] : null,
                'items' => array_values(array_map(
                    fn (array $item): array => ['label' => $item['label'], 'value' => $item['value']],
                    $section['items'] ?? [],
                )),
            ])
            ->all());
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int|string, array{position: int}>
     */
    private function positions(array $ids): array
    {
        $positions = [];

        foreach ($ids as $position => $id) {
            $positions[$id] = ['position' => $position];
        }

        return $positions;
    }

    /**
     * Lists stay as they are: their order is part of the page.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sortKeys(array $values): array
    {
        ksort($values);

        return array_map(fn (mixed $value): mixed => is_array($value) ? self::sortKeys($value) : $value, $values);
    }
}
