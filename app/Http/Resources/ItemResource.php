<?php

namespace App\Http\Resources;

use App\Enums\ItemType;
use App\Models\Item;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Item`. Amounts are null for who may not see them.
 *
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * The relations to load for the viewer, and only those it may see.
     *
     * @return list<string>
     */
    public static function relationsFor(User $viewer): array
    {
        return [
            'image',
            ...(self::seesPrices($viewer) ? ['currentPrice'] : []),
            ...(self::seesUnitCosts($viewer) ? ['currentUnitCost'] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isProduct = $this->type === ItemType::Product;
        $price = $isProduct && self::seesPrices($viewer) ? $this->currentPrice?->amount : null;
        $unitCost = ! $isProduct && self::seesUnitCosts($viewer) ? $this->currentUnitCost?->amount : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'type' => $this->type,
            'portfolio' => $this->portfolio,
            'min_stock' => $this->min_stock,
            'is_active' => $this->is_active,
            'current_price' => $price === null ? null : Money::of($price),
            'current_unit_cost' => $unitCost === null ? null : Money::of($unitCost),
            'show_on_site' => $this->show_on_site,
            'site' => $this->site(),
            'created_at' => $this->created_at,
            'deactivation_reason' => $this->deactivation_reason,
            'deactivated_at' => $this->deactivated_at,
        ];
    }

    /**
     * @return ?array<string, ?string>
     */
    private function site(): ?array
    {
        if ($this->site_slug === null && $this->site_description === null && $this->site_ingredients === null && $this->site_age_range === null && $this->image_upload_id === null) {
            return null;
        }

        return [
            'slug' => $this->site_slug ?? '',
            'description' => $this->site_description ?? '',
            'ingredients' => $this->site_ingredients ?? '',
            'age_range' => $this->site_age_range ?? '',
            'image_url' => $this->image?->url(),
        ];
    }

    private static function seesPrices(User $viewer): bool
    {
        return $viewer->can('items.manage') || $viewer->can('deliveries.create');
    }

    private static function seesUnitCosts(User $viewer): bool
    {
        return $viewer->can('items.manage') || $viewer->can('budgets.manage');
    }
}
