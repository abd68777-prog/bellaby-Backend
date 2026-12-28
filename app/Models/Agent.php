<?php

namespace App\Models;

use App\Enums\LocationType;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property Collection<int, Governorate> $governorates
 */
#[Fillable(['name'])]
class Agent extends Model
{
    /** @use HasFactory<AgentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::created(fn (self $agent) => Location::query()->create(['type' => LocationType::Agent, 'agent_id' => $agent->id]));
    }

    /**
     * @return HasOne<Location, $this>
     */
    public function location(): HasOne
    {
        return $this->hasOne(Location::class);
    }

    /**
     * @return BelongsToMany<Governorate, $this>
     */
    public function governorates(): BelongsToMany
    {
        return $this->belongsToMany(Governorate::class);
    }
}
