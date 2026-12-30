<?php

namespace App\Models;

use App\Enums\DeductionKind;
use App\Enums\DeductionSource;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\DeductionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An amount taken from an employee for a month, or the entry that takes such a
 * deduction back. Entries are only added.
 *
 * @property int $id
 * @property int $user_id
 * @property string $month Y-m.
 * @property numeric-string $amount Positive for a counter-entry too.
 * @property DeductionSource $source
 * @property string $reason
 * @property ?int $task_id
 * @property ?int $investigation_id
 * @property ?int $reverses_id The deduction this one takes back.
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property User $user
 * @property User $creator
 * @property ?Deduction $reversal
 */
#[Fillable(['user_id', 'month', 'amount', 'source', 'reason', 'task_id', 'investigation_id', 'reverses_id', 'created_by'])]
class Deduction extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<DeductionFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * The permission that seeing other people's takes.
     */
    public const string VIEW = 'deductions.view';

    public const string CREATE = 'deductions.create';

    /**
     * What `DeductionResource` reads.
     *
     * @var list<string>
     */
    public const array RELATIONS = ['user', 'creator', 'reversal'];

    public function kind(): DeductionKind
    {
        return $this->reverses_id === null ? DeductionKind::Original : DeductionKind::Reversal;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The entry that took this one back.
     *
     * @return HasOne<self, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /**
     * Without the amount and the reason: holders of `audit.view`, such as
     * Monitoring, may not see deductions.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['user_id', 'month', 'source', 'task_id']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'source' => DeductionSource::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
