<?php

namespace App\Models;

use App\Enums\ConfidentialEntity;
use App\Models\Concerns\AppendOnlyBuilder;
use App\Models\Concerns\Confidential;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One view of a confidential file.
 *
 * @property int $id
 * @property int $user_id
 * @property ConfidentialEntity $entity_type
 * @property int $entity_id
 * @property string $entity_title
 * @property CarbonImmutable $viewed_at
 */
#[Fillable(['user_id', 'entity_type', 'entity_id', 'entity_title'])]
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
class AccessLog extends Model
{
    public const string CREATED_AT = 'viewed_at';

    public const null UPDATED_AT = null;

    public static function recordView(User $viewer, Confidential $file): void
    {
        self::query()->create([
            'user_id' => $viewer->id,
            'entity_type' => $file->confidentialEntity(),
            'entity_id' => $file->getKey(),
            'entity_title' => $file->confidentialTitle(),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entity_type' => ConfidentialEntity::class,
            'viewed_at' => 'immutable_datetime',
        ];
    }
}
