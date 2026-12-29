<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SyncBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One push of the app's waiting records.
 *
 * @property int $id
 * @property int $rep_id
 * @property ?int $device_id
 * @property string $app_version
 * @property CarbonImmutable $device_time
 * @property CarbonImmutable $received_at
 * @property ?int $skew_minutes Positive when the phone is ahead; null within the allowed difference.
 */
#[Fillable(['rep_id', 'device_id', 'app_version', 'device_time', 'received_at', 'skew_minutes'])]
class SyncBatch extends Model
{
    /** @use HasFactory<SyncBatchFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'device_time' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'skew_minutes' => 'integer',
        ];
    }
}
