<?php

namespace App\Models;

use App\Enums\UserType;
use App\Enums\WithdrawStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\WithdrawRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Samples or promotional material to take back from a representative into a
 * warehouse. Written by `App\Actions\SaveWithdrawRequest`.
 *
 * @property int $id
 * @property int $rep_id
 * @property int $to_location_id
 * @property WithdrawStatus $status
 * @property string $reason
 * @property int $created_by
 * @property Carbon $created_at
 * @property ?int $confirmed_by
 * @property ?Carbon $confirmed_at
 * @property bool $confirmed_on_behalf
 * @property ?int $cancelled_by
 * @property ?Carbon $cancelled_at
 * @property ?string $cancel_reason
 * @property User $rep
 * @property Location $toLocation
 * @property User $creator
 * @property ?User $confirmer
 * @property ?User $canceller
 * @property Collection<int, WithdrawRequestLine> $lines
 */
#[Fillable(['rep_id', 'to_location_id', 'status', 'reason', 'created_by', 'created_at', 'confirmed_by', 'confirmed_at', 'confirmed_on_behalf', 'cancelled_by', 'cancelled_at', 'cancel_reason'])]
class WithdrawRequest extends Model
{
    use Auditable;

    /** @use HasFactory<WithdrawRequestFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = ['confirmed_on_behalf' => false];

    /**
     * What `App\Http\Resources\WithdrawRequestResource` reads.
     */
    public const array RELATIONS = ['rep', 'toLocation.user', 'toLocation.agent', 'creator', 'confirmer', 'canceller', 'lines.batch.item'];

    public function reference(): string
    {
        return sprintf('WDR-%06d', $this->id);
    }

    /**
     * Those a representative has yet to hand over.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingHandoverBy(Builder $query, User $rep): void
    {
        $query->where('withdraw_requests.rep_id', $rep->id)->where('withdraw_requests.status', WithdrawStatus::Requested);
    }

    /**
     * A representative sees their own; a web user those of the representatives
     * whose stock they see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->type === UserType::Rep) {
            $query->where('withdraw_requests.rep_id', $viewer->id);
        } else {
            $query->whereIn('withdraw_requests.rep_id', Location::query()->visibleTo($viewer)->whereNotNull('locations.user_id')->select('locations.user_id'));
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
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
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<WithdrawRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(WithdrawRequestLine::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['rep_id', 'to_location_id', 'status', 'reason', 'confirmed_at', 'confirmed_on_behalf', 'cancelled_at', 'cancel_reason']),
            'lines' => $this->lines->map(fn (WithdrawRequestLine $line): array => $line->only(['batch_id', 'requested_quantity', 'actual_quantity']))->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rep_id' => 'integer',
            'to_location_id' => 'integer',
            'status' => WithdrawStatus::class,
            'created_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'confirmed_on_behalf' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }
}
