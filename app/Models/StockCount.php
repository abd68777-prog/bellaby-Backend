<?php

namespace App\Models;

use App\Enums\StockCountStatus;
use App\Enums\StockMovementRefType;
use App\Models\Concerns\Auditable;
use Database\Factories\StockCountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A count of a warehouse's shelves. Written by `App\Actions\SaveStockCount`.
 *
 * @property int $id
 * @property int $location_id
 * @property StockCountStatus $status
 * @property ?int $assigned_to
 * @property ?string $note
 * @property int $created_by
 * @property Carbon $created_at
 * @property ?int $submitted_by
 * @property ?Carbon $submitted_at
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?int $on_behalf_of_id
 * @property ?int $adjustments_count
 * @property ?int $cancelled_by
 * @property ?Carbon $cancelled_at
 * @property ?string $cancel_reason
 * @property ?int $lines_count Selected by `withLineCounts()`.
 * @property ?int $differences_count Selected by `withLineCounts()`.
 * @property Location $location
 * @property ?User $assignee
 * @property User $creator
 * @property ?User $submitter
 * @property ?User $approver
 * @property ?User $onBehalfOf
 * @property ?User $canceller
 * @property Collection<int, StockCountLine> $lines
 * @property Collection<int, StockCountReturn> $returns
 * @property Collection<int, StockDiscrepancy> $discrepancies
 */
#[Fillable(['location_id', 'status', 'assigned_to', 'note', 'created_by', 'created_at', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'on_behalf_of_id', 'adjustments_count', 'cancelled_by', 'cancelled_at', 'cancel_reason'])]
class StockCount extends Model
{
    use Auditable;

    /** @use HasFactory<StockCountFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * What `App\Http\Resources\StockCountResource` reads, with `withLineCounts()`.
     */
    public const array RELATIONS = [
        'location.user', 'location.agent', 'assignee', 'creator', 'submitter', 'approver', 'onBehalfOf', 'canceller', 'returns.returner', 'discrepancies',
    ];

    /**
     * The relations of its lines, for the pages of one count.
     */
    public const array LINE_RELATIONS = ['lines.batch.item', 'lines.counter'];

    /**
     * Whoever only counts sees what is assigned to them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->checkPermissionTo('stock_counts.create') && ! $viewer->checkPermissionTo('stock_counts.approve')) {
            $query->where('stock_counts.assigned_to', $viewer->id);
        }
    }

    /**
     * How many batches were counted, and how many differ, this round.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithLineCounts(Builder $query): void
    {
        $current = fn (Builder $lines) => $lines->where('superseded', false);

        $query->withCount([
            'lines as lines_count' => $current,
            'lines as differences_count' => fn (Builder $lines) => $current($lines)->whereColumn('actual_qty', '!=', 'expected_qty'),
        ]);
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
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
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
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('id');
    }

    /**
     * @return HasMany<StockCountReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(StockCountReturn::class)->orderBy('id');
    }

    /**
     * @return HasMany<StockDiscrepancy, $this>
     */
    public function discrepancies(): HasMany
    {
        return $this->hasMany(StockDiscrepancy::class, 'ref_id')
            ->where('ref_type', StockMovementRefType::StockCount->value)
            ->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['location_id', 'status', 'assigned_to', 'note', 'submitted_at', 'approved_at', 'adjustments_count', 'cancelled_at', 'cancel_reason']),
            'lines' => $this->lines()->where('superseded', false)->get()
                ->map(fn (StockCountLine $line): array => $line->only(['batch_id', 'expected_qty', 'actual_qty']))->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'status' => StockCountStatus::class,
            'assigned_to' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'adjustments_count' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }
}
