<?php

namespace App\Models;

use App\Enums\SampleRequestStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\SampleRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Samples or promotional material asked for a representative. It ends
 * dispatched by one transfer, rejected, or cancelled by who asked.
 *
 * @property int $id
 * @property int $rep_id
 * @property int $requested_by
 * @property SampleRequestStatus $status
 * @property string $reason
 * @property ?string $reject_reason
 * @property ?string $cancel_reason
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 * @property User $rep
 * @property User $requester
 * @property ?User $decider
 * @property ?Transfer $transfer
 * @property Collection<int, SampleRequestLine> $lines
 */
#[Fillable(['rep_id', 'requested_by', 'status', 'reason', 'reject_reason', 'cancel_reason', 'decided_by', 'decided_at', 'created_at'])]
class SampleRequest extends Model
{
    use Auditable;

    /** @use HasFactory<SampleRequestFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * What `App\Http\Resources\SampleRequestResource` reads.
     */
    public const array RELATIONS = ['rep', 'requester', 'decider', 'transfer', 'lines.item'];

    public function reference(): string
    {
        return self::referenceOf($this->id);
    }

    public static function referenceOf(int $id): string
    {
        return sprintf('SMP-%06d', $id);
    }

    /**
     * Who asked sees their own; who dispatches sees those of the
     * representatives whose stock they see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->where(function (Builder $any) use ($viewer): void {
            $any->where('sample_requests.requested_by', $viewer->id);

            if ($viewer->can('transfers.create')) {
                $any->orWhereIn('sample_requests.rep_id', Location::query()->visibleTo($viewer)->whereNotNull('locations.user_id')->select('locations.user_id'));
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Who dispatched, rejected or cancelled it.
     *
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return HasOne<Transfer, $this>
     */
    public function transfer(): HasOne
    {
        return $this->hasOne(Transfer::class);
    }

    /**
     * @return HasMany<SampleRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SampleRequestLine::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['rep_id', 'reason', 'status', 'reject_reason', 'cancel_reason', 'decided_at']),
            'lines' => $this->lines->map(fn (SampleRequestLine $line): array => $line->only(['item_id', 'requested_quantity', 'dispatched_quantity']))->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rep_id' => 'integer', 'requested_by' => 'integer', 'status' => SampleRequestStatus::class, 'decided_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
