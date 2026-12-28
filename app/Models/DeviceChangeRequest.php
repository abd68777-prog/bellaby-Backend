<?php

namespace App\Models;

use App\Enums\DeviceChangeRequestStatus;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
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
 * @property ?Device $oldDevice
 * @property ?User $decidedBy
 */
#[Fillable(['user_id', 'device_identifier', 'device_name', 'app_version', 'old_device_id', 'note', 'status'])]
class DeviceChangeRequest extends Model
{
    use Auditable;

    /** @use HasFactory<DeviceChangeRequestFactory> */
    use HasFactory;

    private const int WORK_HOURS_TO_DECIDE = 24;

    /**
     * When IT must have decided, or null once it has.
     */
    public function dueAt(): ?CarbonImmutable
    {
        return $this->status === DeviceChangeRequestStatus::Pending
            ? app(BusinessCalendar::class)->addWorkHours($this->created_at, self::WORK_HOURS_TO_DECIDE)
            : null;
    }

    /**
     * The phone that the new one replaces: until the decision, whichever is
     * bound now.
     */
    public function replacedDevice(): ?Device
    {
        if ($this->status !== DeviceChangeRequestStatus::Pending) {
            return $this->oldDevice;
        }

        $device = $this->user->currentDevice;

        return $device?->identifier === $this->device_identifier ? null : $device;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'user_id' => $this->user_id,
            'new_device_id' => $this->device_identifier,
            'old_device_id' => $this->old_device_id,
            'status' => $this->status,
            'reason' => $this->reason,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function oldDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'old_device_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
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
