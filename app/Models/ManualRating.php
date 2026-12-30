<?php

namespace App\Models;

use App\Enums\RatingScale;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\ManualRatingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The executive's own rating of an employee for a month, for the work the
 * system does not see. It may change until the month is closed.
 *
 * @property int $id
 * @property int $user_id
 * @property string $month Y-m.
 * @property RatingScale $score
 * @property ?string $note
 * @property int $rated_by
 * @property CarbonImmutable $rated_at
 * @property User $rater
 */
#[Fillable(['user_id', 'month', 'score', 'note', 'rated_by', 'rated_at'])]
class ManualRating extends Model
{
    use Auditable;

    /** @use HasFactory<ManualRatingFactory> */
    use HasFactory;

    /**
     * The permission that giving one takes.
     */
    public const string RATE = 'ratings.manual';

    /**
     * @return BelongsTo<User, $this>
     */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rated_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['user_id', 'month', 'score', 'note']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['score' => RatingScale::class, 'rated_at' => 'immutable_datetime'];
    }
}
