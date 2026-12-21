<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The first response to a create request, replayed when the client retries it.
 *
 * @property int $user_id
 * @property string $key
 * @property string $fingerprint
 * @property int $response_status
 * @property string $response_body
 * @property Carbon $expires_at
 */
#[Fillable(['user_id', 'key', 'fingerprint', 'response_status', 'response_body', 'expires_at'])]
class IdempotencyKey extends Model
{
    use MassPrunable;

    public const int LIFETIME_HOURS = 24;

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
