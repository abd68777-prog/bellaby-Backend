<?php

namespace App\Models;

use App\Enums\VisitVerification;
use Carbon\CarbonImmutable;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A representative's visit to a point.
 *
 * @property int $id
 * @property int $rep_id
 * @property int $visit_point_id
 * @property CarbonImmutable $started_at
 * @property ?CarbonImmutable $ended_at
 * @property ?string $next_action
 * @property VisitVerification $verification_status
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $decision_reason
 * @property User $rep
 */
#[Fillable(['client_uuid', 'rep_id', 'visit_point_id', 'started_at', 'ended_at', 'next_action', 'verification_status', 'decided_by', 'decided_at', 'decision_reason'])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['verification_status' => 'OK'];

    /**
     * Rejected visits are left out of every figure.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('visits.verification_status', '!=', VisitVerification::Rejected);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'verification_status' => VisitVerification::class,
            'decided_at' => 'datetime',
        ];
    }
}
