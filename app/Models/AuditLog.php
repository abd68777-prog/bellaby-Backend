<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Models\Concerns\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who did what, and what it changed. Written through the Auditable trait.
 *
 * @property int $id
 * @property ?int $user_id
 * @property ?int $on_behalf_of_id
 * @property AuditAction $action
 * @property AuditEntity $entity_type
 * @property int $entity_id
 * @property ?array<string, mixed> $before
 * @property ?array<string, mixed> $after
 * @property ?string $ip
 * @property CarbonImmutable $created_at
 */
#[Fillable(['user_id', 'on_behalf_of_id', 'action', 'entity_type', 'entity_id', 'before', 'after', 'ip'])]
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
class AuditLog extends Model
{
    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whose delegation the user acted by.
     *
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'entity_type' => AuditEntity::class,
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
