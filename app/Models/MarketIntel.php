<?php

namespace App\Models;

use App\Enums\IntelType;
use Carbon\CarbonImmutable;
use Database\Factories\MarketIntelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a representative learned about the market.
 *
 * @property int $id
 * @property string $client_uuid
 * @property int $rep_id
 * @property IntelType $type
 * @property array<string, mixed> $fields Those of its type in `App\Support\MarketIntelFields`.
 * @property CarbonImmutable $reported_at
 * @property CarbonImmutable $received_at
 */
#[Table('market_intel', timestamps: false)]
#[Fillable(['client_uuid', 'rep_id', 'type', 'fields', 'reported_at', 'received_at'])]
class MarketIntel extends Model
{
    /** @use HasFactory<MarketIntelFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => IntelType::class,
            'fields' => 'array',
            'reported_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }
}
