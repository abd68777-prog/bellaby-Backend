<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * A representative's token. It works only while its device stays bound.
 *
 * @property ?int $device_id
 * @property ?Device $device
 */
class PersonalAccessToken extends SanctumToken
{
    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
