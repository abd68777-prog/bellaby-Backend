<?php

namespace App\Models;

use Database\Factories\ComparisonGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Employees whose scores are compared with each other. It is only an id here:
 * what it is called and who is in it can change every month.
 *
 * @property int $id
 */
class ComparisonGroup extends Model
{
    /** @use HasFactory<ComparisonGroupFactory> */
    use HasFactory;

    /**
     * @return HasMany<ComparisonGroupVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ComparisonGroupVersion::class);
    }
}
