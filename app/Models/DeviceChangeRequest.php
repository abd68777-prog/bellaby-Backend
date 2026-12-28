<?php

namespace App\Models;

use App\Enums\DeviceChangeRequestStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DeviceChangeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A representative's request to work on another phone.
 *
 * @property int $id
 * @property int $user_id
 * @property string $device_identifier
 * @property ?string $device_name
 * @property ?string $app_version
 * @property ?int $old_device_id
 * @property ?string $note
 * @property DeviceChangeRequestStatus $status
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $reason
 * @property ?CarbonImmutable $session_issued_at
 * @property CarbonImmutable $created_at
 * @property User $user
 */
#[Fillable(['user_id', 'device_identifier', 'device_name', 'app_version', 'old_device_id', 'note', 'status'])]
class DeviceChangeRequest extends Model
{
    /** @use HasFactory<DeviceChangeRequestFactory> */
    use HasFactory;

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
            'status' => DeviceChangeRequestStatus::class,
            'decided_at' => 'immutable_datetime',
            'session_issued_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
