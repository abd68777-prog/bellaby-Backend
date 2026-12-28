<?php

namespace App\Models;

use App\Enums\SecurityEventKind;
use Carbon\CarbonImmutable;
use Database\Factories\SecurityEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
 * @property ?CarbonImmutable $handled_at
 */
#[Fillable(['kind', 'email', 'phone', 'device_identifier', 'ip', 'occurred_at', 'handled_at'])]
class SecurityEvent extends Model
{
    /** @use HasFactory<SecurityEventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SecurityEventKind::class,
            'occurred_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
        ];
    }
}
