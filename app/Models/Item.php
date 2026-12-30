<?php

namespace App\Models;

use App\Enums\ItemType;
use App\Enums\Portfolio;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A product, a sample or promotional material. Never deleted: deactivated. Its
 * type is fixed, as each type has its own stock and amounts.
 *
 * @property int $id
 * @property string $name
 * @property string $sku
 * @property ItemType $type
 * @property ?Portfolio $portfolio
 * @property ?int $min_stock
 * @property bool $is_active
 * @property bool $show_on_site
 * @property ?string $site_slug
 * @property ?string $site_description
 * @property ?string $site_ingredients
 * @property ?string $site_age_range
 * @property ?string $image_upload_id
 * @property ?string $deactivation_reason
 * @property ?Carbon $deactivated_at
 * @property ?Carbon $created_at
 */
#[Fillable(['name', 'sku', 'type', 'portfolio', 'min_stock', 'is_active', 'show_on_site', 'site_slug', 'site_description', 'site_ingredients', 'site_age_range', 'image_upload_id', 'deactivation_reason', 'deactivated_at'])]
class Item extends Model
{
    use Auditable;

    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'show_on_site' => false];

    /**
     * @return HasMany<ItemPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class);
    }

    /**
     * @return HasMany<UnitCost, $this>
     */
    public function unitCosts(): HasMany
    {
        return $this->hasMany(UnitCost::class);
    }

    /**
     * The price that applies today.
     *
     * @return HasOne<ItemPrice, $this>
     */
    public function currentPrice(): HasOne
    {
        return $this->hasOne(ItemPrice::class)->ofMany(['starts_on' => 'max'], fn (Builder $query) => $query->where('starts_on', '<=', app(BusinessCalendar::class)->today()));
    }

    /**
     * The unit cost that applies today.
     *
     * @return HasOne<UnitCost, $this>
     */
    public function currentUnitCost(): HasOne
    {
        return $this->hasOne(UnitCost::class)->ofMany(['starts_on' => 'max'], fn (Builder $query) => $query->where('starts_on', '<=', app(BusinessCalendar::class)->today()));
    }

    /**
     * What visitors of the website may see: products alone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnSite(Builder $query): void
    {
        $query->where(['type' => ItemType::Product, 'is_active' => true, 'show_on_site' => true]);
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'image_upload_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'name', 'sku', 'type', 'portfolio', 'min_stock', 'is_active', 'show_on_site',
            'site_slug', 'site_description', 'site_ingredients', 'site_age_range', 'image_upload_id', 'deactivation_reason',
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'portfolio' => Portfolio::class,
            'min_stock' => 'integer',
            'is_active' => 'boolean',
            'show_on_site' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }
}
