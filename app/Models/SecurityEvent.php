<?php

namespace App\Models;

use App\Enums\BlockType;
use App\Enums\SecurityEventAction;
use App\Enums\SecurityEventKind;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\SecurityEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A refused attempt to use the system, for IT to review.
 *
 * @property int $id
 * @property SecurityEventKind $kind
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $device_identifier
 * @property ?string $ip
 * @property CarbonImmutable $occurred_at
 * @property ?SecurityEventAction $action
 * @property ?string $note
 * @property ?int $handled_by
 * @property ?CarbonImmutable $handled_at
 * @property ?int $block_id
 * @property ?User $handledBy
 */
#[Fillable(['kind', 'email', 'phone', 'device_identifier', 'ip', 'occurred_at', 'handled_at'])]
class SecurityEvent extends Model
{
    use Auditable;

    /** @use HasFactory<SecurityEventFactory> */
    use HasFactory;

    /**
     * What a block of this attempt stops. The phone number comes last: it also
     * locks its owner out of the phone they may use.
     *
     * @return ?array{BlockType, string}
     */
    public function blockTarget(): ?array
    {
        return match (true) {
            $this->device_identifier !== null => [BlockType::Device, $this->device_identifier],
            $this->email !== null => [BlockType::Email, $this->email],
            $this->phone !== null => [BlockType::Phone, $this->phone],
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'action' => $this->action,
            'note' => $this->note,
            'handled_at' => $this->handled_at,
            'block_id' => $this->block_id,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SecurityEventKind::class,
            'action' => SecurityEventAction::class,
            'occurred_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
        ];
    }
}
