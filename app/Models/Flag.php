<?php

namespace App\Models;

use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\VisitVerification;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\FlagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something monitoring should look into, raised by the system.
 *
 * @property int $id
 * @property FlagType $type
 * @property FlagStatus $status
 * @property int $subject_user_id Whose record it is.
 * @property FlagRefType $ref_type
 * @property int $ref_id
 * @property string $occurrence The day of a flag that comes again, Y-m-d; empty for the rest.
 * @property array<string, mixed> $details
 * @property ?CarbonImmutable $due_at
 * @property ?int $closed_by
 * @property ?CarbonImmutable $closed_at
 * @property ?string $note
 * @property CarbonImmutable $created_at
 * @property User $subject
 * @property ?User $closer
 * @property ?Investigation $investigation
 */
#[Fillable(['type', 'status', 'subject_user_id', 'ref_type', 'ref_id', 'occurrence', 'details', 'due_at', 'closed_by', 'closed_at', 'note'])]
class Flag extends Model
{
    use Auditable;

    /** @use HasFactory<FlagFactory> */
    use HasFactory;

    /**
     * The permission that handling one takes.
     */
    public const string DECIDE = 'flags.decide';

    /**
     * What `App\Http\Resources\FlagResource` reads.
     */
    public const array RELATIONS = ['subject', 'closer', 'investigation'];

    /**
     * How long before its deadline a flag is near it.
     */
    private const int NEAR_WORK_HOURS = 8;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'OPEN'];

    /**
     * Closes the open ones among these: what raised them is gone.
     *
     * @param  Builder<self>  $flags
     * @return int How many were closed.
     */
    public static function autoClear(Builder $flags): int
    {
        return $flags->where('status', FlagStatus::Open)->update(['status' => FlagStatus::AutoCleared, 'closed_at' => now(), 'due_at' => null]);
    }

    /**
     * Closes the open ones among these by the decision on the visits they are
     * about: confirming a visit clears them, rejecting it confirms them.
     *
     * @param  Builder<self>  $flags
     * @return int How many were closed.
     */
    public static function closeByDecision(Builder $flags, User $user, VisitVerification $decision, ?string $note): int
    {
        return $flags->where('status', FlagStatus::Open)->update([
            'status' => $decision === VisitVerification::Rejected ? FlagStatus::Confirmed : FlagStatus::Cleared,
            'closed_by' => $user->id,
            'closed_at' => now(),
            'note' => $note,
            'due_at' => null,
        ]);
    }

    /**
     * Those about one record.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAbout(Builder $query, FlagRefType $refType, int $refId): void
    {
        $query->where(['ref_type' => $refType, 'ref_id' => $refId]);
    }

    /**
     * Those still open with little of their time left, or none.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNearDeadline(Builder $query): void
    {
        $query->where('status', FlagStatus::Open)->where('due_at', '<=', app(BusinessCalendar::class)->addWorkHours(now(), self::NEAR_WORK_HOURS));
    }

    /**
     * The work hours it waited for whoever closed it. Null while it is open, or
     * when what raised it went away by itself.
     */
    public function handlingWorkHours(): ?float
    {
        return $this->closed_by === null || $this->closed_at === null
            ? null
            : round(app(BusinessCalendar::class)->workHoursBetween($this->created_at, $this->closed_at), 1);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * The file that escalating it opened.
     *
     * @return HasOne<Investigation, $this>
     */
    public function investigation(): HasOne
    {
        return $this->hasOne(Investigation::class, 'opened_from_flag_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['type', 'status', 'subject_user_id', 'ref_type', 'ref_id', 'closed_at', 'note']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => FlagType::class,
            'status' => FlagStatus::class,
            'ref_type' => FlagRefType::class,
            'details' => 'array',
            'due_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
