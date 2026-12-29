<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DisputeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A legal file. So far only referring a debt opens one (BE-51 has the rest).
 *
 * @property int $id
 * @property string $title
 * @property ?int $delivery_id
 * @property ?int $customer_id
 * @property DisputeStatus $status
 * @property ?string $description
 * @property int $opened_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['title', 'delivery_id', 'customer_id', 'status', 'description', 'opened_by', 'created_at'])]
class Dispute extends Model
{
    /** @use HasFactory<DisputeFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => DisputeStatus::class, 'created_at' => 'datetime'];
    }
}
