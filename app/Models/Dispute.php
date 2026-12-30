<?php

namespace App\Models;

use App\Enums\ConfidentialEntity;
use App\Enums\DisputeDecisionType;
use App\Enums\DisputeRisk;
use App\Enums\DisputeSource;
use App\Enums\DisputeStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\Confidential;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\DisputeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A confidential legal file, opened directly or by referring a debt.
 *
 * @property int $id
 * @property string $title
 * @property ?int $delivery_id
 * @property ?int $customer_id
 * @property DisputeSource $source
 * @property DisputeStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property int $status_changed_by
 * @property ?string $description
 * @property ?DisputeRisk $risk_level
 * @property ?numeric-string $risk_value
 * @property ?string $recommendation
 * @property ?CarbonImmutable $recommended_at
 * @property ?DisputeDecisionType $decision_type
 * @property ?string $decision_text
 * @property ?string $decision_reason
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $close_reason
 * @property ?CarbonImmutable $closed_at Of either end.
 * @property int $opened_by
 * @property CarbonImmutable $created_at
 * @property ?Customer $customer
 * @property User $opener
 * @property User $statusChanger
 * @property ?User $decider
 * @property Collection<int, DisputeStage> $stages
 */
#[Fillable([
    'title', 'delivery_id', 'customer_id', 'source', 'status', 'status_changed_at', 'status_changed_by', 'description',
    'risk_level', 'risk_value', 'recommendation', 'recommended_at', 'decision_type', 'decision_text', 'decision_reason',
    'decided_by', 'decided_at', 'close_reason', 'closed_at', 'opened_by', 'created_at',
])]
class Dispute extends Model implements Confidential
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<DisputeFactory> */
    use HasFactory;

    public const string DECIDE = 'disputes.decide';

    /**
     * What `DisputeResource` reads.
     *
     * @var list<string>
     */
    public const array RELATIONS = ['customer', 'opener', 'decider', 'stages.doer', 'stages.attachments'];

    public $timestamps = false;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Who referred the debt, when it was opened so.
     *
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
     * The completed stages, in order.
     *
     * @return HasMany<DisputeStage, $this>
     */
    public function stages(): HasMany
    {
        return $this->hasMany(DisputeStage::class)->orderBy('stage');
    }

    public function confidentialEntity(): ConfidentialEntity
    {
        return ConfidentialEntity::Dispute;
    }

    public function confidentialTitle(): string
    {
        return $this->title;
    }

    /**
     * Without what the file says: monitoring reads the log, and not the files.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['status']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => DisputeSource::class,
            'status' => DisputeStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'risk_level' => DisputeRisk::class,
            'risk_value' => 'decimal:2',
            'recommended_at' => 'immutable_datetime',
            'decision_type' => DisputeDecisionType::class,
            'decided_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
