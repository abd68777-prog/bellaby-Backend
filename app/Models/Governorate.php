<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\GovernorateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Never deleted or deactivated.
 *
 * @property int $id
 * @property int $region_id The region it is in now; `governorate_regions` keeps what each month counts.
 * @property string $name
 * @property Collection<int, Agent> $agents
 * @property ?int $region_in_month Selected by `withRegionIn()`.
 */
#[Fillable(['region_id', 'name'])]
class Governorate extends Model
{
    use Auditable;

    /** @use HasFactory<GovernorateFactory> */
    use HasFactory;

    /**
     * Adds `region_in_month`: the region it counts in, in that month (Y-m).
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithRegionIn(Builder $query, string $month): void
    {
        $query->select('governorates.*')->selectRaw(<<<'SQL'
            COALESCE(
                (SELECT history.region_id FROM governorate_regions AS history
                    WHERE history.governorate_id = governorates.id AND history.effective_month <= ?
                    ORDER BY history.effective_month DESC LIMIT 1),
                governorates.region_id
            ) AS region_in_month
            SQL, [$month]);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return BelongsToMany<Agent, $this>
     */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class);
    }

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
        return ['region_id' => 'integer', 'region_in_month' => 'integer'];
    }
}
