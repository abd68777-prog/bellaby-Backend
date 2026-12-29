<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\GovernorateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Never deleted or deactivated.
 *
 * @property int $id
 * @property int $region_id The region it is in now; `governorate_regions` keeps what each month counts.
 * @property string $name
 */
#[Fillable(['region_id', 'name'])]
class Governorate extends Model
{
    use Auditable;

    /** @use HasFactory<GovernorateFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['region_id' => $this->region_id, 'name' => $this->name];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['region_id' => 'integer'];
    }
}
