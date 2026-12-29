<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A confirmation from the app that was refused because the transfer had been
 * cancelled: the warehouse then knows the goods may have arrived.
 *
 * @property int $id
 * @property string $client_uuid
 * @property int $transfer_id
 * @property int $user_id
 * @property CarbonImmutable $attempted_at By the phone's clock.
 * @property CarbonImmutable $received_at
 * @property User $user
 */
#[Fillable(['client_uuid', 'transfer_id', 'user_id', 'attempted_at', 'received_at'])]
class RejectedReceipt extends Model
{
    public $timestamps = false;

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
        return ['attempted_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime'];
    }
}
