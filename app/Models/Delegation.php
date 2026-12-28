<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\DelegationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A temporary hand-over of the delegator's delegable permissions.
 *
 * @property int $id
 * @property int $delegator_id
 * @property int $delegate_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ?CarbonImmutable $ended_at
 * @property User $delegator
 * @property User $delegate
 */
#[Fillable(['delegator_id', 'delegate_id', 'starts_on', 'ends_on'])]
class Delegation extends Model
{
    use Auditable;

    /** @use HasFactory<DelegationFactory> */
    use HasFactory;

    /**
     * Neither ended early nor over by date: current or still to come.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ended_at')->where('ends_on', '>=', app(BusinessCalendar::class)->today());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->open()->where('starts_on', '<=', app(BusinessCalendar::class)->today());
    }

    public function isCurrent(): bool
    {
        $today = app(BusinessCalendar::class)->today();

        return $this->ended_at === null
            && $this->starts_on->toDateString() <= $today
            && $this->ends_on->toDateString() >= $today;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'delegator_id' => $this->delegator_id,
            'delegate_id' => $this->delegate_id,
            'from' => $this->starts_on->toDateString(),
            'to' => $this->ends_on->toDateString(),
            'ended_at' => $this->ended_at,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
