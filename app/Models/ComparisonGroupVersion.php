<?php

namespace App\Models;

use Database\Factories\ComparisonGroupVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A comparison group as one set has it.
 *
 * @property int $id
 * @property int $comparison_group_set_id
 * @property int $comparison_group_id The contract's `id`.
 * @property string $name
 * @property list<string> $role_keys
 * @property string $agent_coefficient What an agent's total is multiplied by.
 * @property Collection<int, User> $users Those named in it, whatever their role.
 * @property ComparisonGroupSet $set
 */
#[Fillable(['comparison_group_set_id', 'comparison_group_id', 'name', 'role_keys', 'agent_coefficient'])]
class ComparisonGroupVersion extends Model
{
    /** @use HasFactory<ComparisonGroupVersionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<ComparisonGroupSet, $this>
     */
    public function set(): BelongsTo
    {
        return $this->belongsTo(ComparisonGroupSet::class, 'comparison_group_set_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('users.name')->orderBy('users.id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role_keys' => 'array', 'agent_coefficient' => 'decimal:2'];
    }
}
