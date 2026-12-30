<?php

namespace App\Models;

use App\Enums\Classification;
use App\Enums\ConfidentialEntity;
use App\Enums\InvestigationStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\Confidential;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\InvestigationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A confidential file on what someone may have done.
 *
 * @property int $id
 * @property int $subject_user_id Whom it is about.
 * @property ?int $opened_from_flag_id Null when it was opened directly.
 * @property string $title
 * @property ?string $description
 * @property InvestigationStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property int $status_changed_by
 * @property ?Classification $classification
 * @property ?string $proposed_action
 * @property ?string $close_reason
 * @property ?string $decision_text
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property int $opened_by
 * @property CarbonImmutable $created_at
 * @property User $subject
 * @property User $opener
 * @property User $statusChanger
 * @property ?User $decider
 * @property ?Deduction $deduction
 * @property Collection<int, InvestigationStage> $stages
 * @property int $access_count Once counted.
 */
#[Fillable([
    'subject_user_id', 'opened_from_flag_id', 'title', 'description', 'status', 'status_changed_at', 'status_changed_by',
    'classification', 'proposed_action', 'close_reason', 'decision_text', 'decided_by', 'decided_at', 'opened_by',
])]
class Investigation extends Model implements Confidential
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<InvestigationFactory> */
    use HasFactory;

    /**
     * The permission that knowing of one takes.
     */
    public const string VIEW = 'investigations.view';

    public const string DECIDE = 'investigations.decide';

    /**
     * What `InvestigationResource` reads.
     *
     * @var list<string>
     */
    public const array RELATIONS = ['subject', 'opener', 'decider', 'deduction', 'stages.doer', 'stages.attachments'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'STAGE_1'];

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
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function statusChanger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * What the decision took, whether or not it was reversed since.
     *
     * @return HasOne<Deduction, $this>
     */
    public function deduction(): HasOne
    {
        return $this->hasOne(Deduction::class)->whereNull('reverses_id');
    }

    /**
     * The completed stages, in order.
     *
     * @return HasMany<InvestigationStage, $this>
     */
    public function stages(): HasMany
    {
        return $this->hasMany(InvestigationStage::class)->orderBy('stage');
    }

    /**
     * @return HasMany<AccessLog, $this>
     */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class, 'entity_id')->where('entity_type', ConfidentialEntity::Investigation);
    }

    public function isAbout(User $user): bool
    {
        return $this->subject_user_id === $user->id;
    }

    public function confidentialEntity(): ConfidentialEntity
    {
        return ConfidentialEntity::Investigation;
    }

    public function confidentialTitle(): string
    {
        return $this->title;
    }

    /**
     * Without whom and what it is about: the one it is about may read the log.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['status']);
    }

    /**
     * Nobody sees a file about themselves, whatever they may see.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->where('subject_user_id', '!=', $viewer->id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvestigationStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'classification' => Classification::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
