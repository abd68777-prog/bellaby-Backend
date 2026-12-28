<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\LocationType;
use App\Enums\StockHoldKind;
use App\Models\Concerns\Auditable;
use Carbon\CarbonInterface;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Units of an item with one batch number and expiry date.
 *
 * @property int $id
 * @property int $item_id
 * @property string $batch_no
 * @property string $expiry_date Y-m-d.
 * @property BatchStatus $status
 * @property ?CarbonInterface $suspended_at
 * @property ?int $suspended_by
 * @property ?string $suspended_reason
 * @property Item $item
 * @property ?User $suspender
 */
#[Fillable(['item_id', 'batch_no', 'expiry_date', 'status'])]
class Batch extends Model
{
    use Auditable;

    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'ACTIVE'];

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function suspender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /**
     * The quantities of the contract's `Batch`.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithTotals(Builder $query): void
    {
        $query->addSelect([
            'batches.*',
            'received_total' => self::receivedTotal(),
            'warehouse_on_hand' => self::warehouseOnHand(),
            'on_hand_total' => self::onHandTotal(),
            'in_transit_total' => self::inTransitTotal(),
        ]);
    }

    /**
     * What receipts brought in, without the reversed ones.
     */
    public static function receivedTotal(): QueryBuilder
    {
        return DB::table('stock_receipt_lines')
            ->join('stock_receipts', 'stock_receipts.id', 'stock_receipt_lines.stock_receipt_id')
            ->whereColumn('stock_receipt_lines.batch_id', 'batches.id')
            ->whereNull('stock_receipts.reversed_at')
            ->selectRaw('COALESCE(SUM(stock_receipt_lines.quantity), 0)');
    }

    /**
     * Available in the warehouses: on hand less what is held.
     */
    public static function warehouseOnHand(): QueryBuilder
    {
        return DB::table('stock_balances')
            ->join('locations', 'locations.id', 'stock_balances.location_id')
            ->whereColumn('stock_balances.batch_id', 'batches.id')
            ->where('locations.type', LocationType::Warehouse->value)
            ->selectRaw('COALESCE(SUM(stock_balances.on_hand - stock_balances.held), 0)');
    }

    /**
     * Every unit at every place, except those on their way: they count in
     * `inTransitTotal()` until they are confirmed.
     */
    public static function onHandTotal(): QueryBuilder
    {
        return DB::query()->selectRaw(
            '(SELECT COALESCE(SUM(on_hand), 0) FROM stock_balances WHERE stock_balances.batch_id = batches.id)'
            .' - (SELECT COALESCE(SUM(quantity), 0) FROM stock_holds WHERE stock_holds.batch_id = batches.id AND kind = ? AND released_at IS NULL)',
            [StockHoldKind::InTransit->value],
        );
    }

    public static function inTransitTotal(): QueryBuilder
    {
        return DB::table('stock_holds')
            ->whereColumn('stock_holds.batch_id', 'batches.id')
            ->where('kind', StockHoldKind::InTransit->value)
            ->whereNull('released_at')
            ->selectRaw('COALESCE(SUM(quantity), 0)');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['batch_no', 'status', 'suspended_at', 'suspended_by', 'suspended_reason']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['item_id' => 'integer', 'status' => BatchStatus::class, 'suspended_at' => 'datetime', 'suspended_by' => 'integer'];
    }
}
