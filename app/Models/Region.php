<?php

namespace App\Models;

use App\Enums\RegionClass;
use App\Models\Concerns\Auditable;
use Database\Factories\RegionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An operational region of a country. Never deleted or deactivated.
 *
 * @property int $id
 * @property int $country_id
 * @property string $name
 * @property RegionClass $class
 */
#[Fillable(['country_id', 'name', 'class'])]
class Region extends Model
{
    use Auditable;

    /** @use HasFactory<RegionFactory> */
    use HasFactory;

    /**
     * @return HasMany<Governorate, $this>
     */
    public function governorates(): HasMany
    {
        return $this->hasMany(Governorate::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['country_id' => $this->country_id, 'name' => $this->name, 'class' => $this->class];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['country_id' => 'integer', 'class' => RegionClass::class];
    }
}
