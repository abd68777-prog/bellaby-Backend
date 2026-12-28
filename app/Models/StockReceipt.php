<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods that entered a warehouse. Written by `App\Actions\SaveStockReceipt` only.
 *
 * @property int $id
 * @property int $location_id
 * @property ?string $note
 * @property string $received_on Business date the goods arrived, Y-m-d.
 * @property int $created_by
 * @property Carbon $received_at When the server got it.
 * @property ?Carbon $reversed_at
 * @property ?int $reversed_by
 * @property ?string $reverse_reason
 * @property Location $location
 * @property User $creator
 * @property ?User $reverser
 * @property Collection<int, StockReceiptLine> $lines
 */
#[Fillable(['location_id', 'note', 'received_on', 'created_by', 'received_at', 'reversed_at', 'reversed_by', 'reverse_reason'])]
class StockReceipt extends Model
{
    use Auditable;

    public $timestamps = false;

    /**
     * `reference()` in SQL, to search by it. LPAD would cut a longer id.
     */
    public const string REFERENCE_SQL = "CONCAT('RCV-', LPAD(stock_receipts.id, GREATEST(6, LENGTH(stock_receipts.id)), '0'))";

    /**
     * What the resource reads.
     */
    public const array RELATIONS = ['location.user', 'location.agent', 'creator', 'reverser', 'lines.batch.item'];

    public function reference(): string
    {
        return sprintf('RCV-%06d', $this->id);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * In the order they were sent.
     *
     * @return HasMany<StockReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockReceiptLine::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'location_id' => $this->location_id,
            'received_on' => $this->received_on,
            'note' => $this->note,
            'lines' => $this->lines->map(fn (StockReceiptLine $line): array => $line->only(['batch_id', 'quantity']))->all(),
            'reversed_at' => $this->reversed_at,
            'reverse_reason' => $this->reverse_reason,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['location_id' => 'integer', 'received_at' => 'datetime', 'reversed_at' => 'datetime'];
    }
}
