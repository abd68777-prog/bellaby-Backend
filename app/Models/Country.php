<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fixed: the migration creates the countries.
 *
 * @property int $id
 * @property string $name
 */
class Country extends Model
{
    /**
     * @return HasMany<Region, $this>
     */
    public function regions(): HasMany
    {
        return $this->hasMany(Region::class)->orderBy('id');
    }
}
