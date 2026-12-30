<?php

namespace App\Models;

use App\Enums\ConfidentialEntity;
use App\Enums\LegalDocumentCategory;
use App\Enums\LegalDocumentStatus;
use App\Enums\SettingGroup;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\Confidential;
use App\Models\Concerns\ForbidsDeletion;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\LegalDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A contract, a license or another paper of the legal department. Its file and
 * its dates change by a new version alone.
 *
 * @property int $id
 * @property string $title
 * @property LegalDocumentCategory $category
 * @property list<string> $parties
 * @property int $version
 * @property ?CarbonImmutable $starts_on
 * @property ?CarbonImmutable $expires_on Its last day in force.
 * @property ?int $alert_days Without its own it follows the setting.
 * @property ?string $intentional_expiry_reason
 * @property ?CarbonImmutable $intentionally_expired_at
 * @property ?int $intentionally_expired_by
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property LegalDocumentStatus $status Needs `withStatus`.
 * @property int $effective_alert_days Needs `withStatus`.
 * @property Collection<int, LegalDocumentVersion> $versions
 */
#[Fillable([
    'title', 'category', 'parties', 'version', 'starts_on', 'expires_on', 'alert_days',
    'intentional_expiry_reason', 'intentionally_expired_at', 'intentionally_expired_by', 'created_by', 'created_at',
])]
class LegalDocument extends Model implements Confidential
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<LegalDocumentFactory> */
    use HasFactory;

    public const string MANAGE = 'legal.manage';

    /**
     * What `LegalDocumentResource` reads.
     *
     * @var list<string>
     */
    public const array RELATIONS = ['versions.file', 'versions.creator'];

    private const string STATUS = <<<'SQL'
        CASE
            WHEN intentionally_expired_at IS NOT NULL THEN 'INTENTIONALLY_EXPIRED'
            WHEN expires_on IS NULL THEN 'ACTIVE'
            WHEN expires_on < CAST(? AS DATE) THEN 'EXPIRED'
            WHEN expires_on <= DATE_ADD(CAST(? AS DATE), INTERVAL COALESCE(alert_days, ?) DAY) THEN 'EXPIRING'
            ELSE 'ACTIVE'
        END
        SQL;

    public $timestamps = false;

    /**
     * @return HasMany<LegalDocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(LegalDocumentVersion::class)->orderBy('version');
    }

    public function confidentialEntity(): ConfidentialEntity
    {
        return ConfidentialEntity::LegalDocument;
    }

    public function confidentialTitle(): string
    {
        return $this->title;
    }

    /**
     * Without the title, the parties and the reasons: monitoring and IT read
     * the log, and not the documents.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['category', 'version', 'alert_days']),
            'starts_on' => $this->starts_on?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'status' => $this->currentStatus(),
        ];
    }

    public function currentStatus(): LegalDocumentStatus
    {
        return self::query()->withStatus()->findOrFail($this->id)->status;
    }

    /**
     * Selects `status` as of today, and `effective_alert_days`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withStatus(Builder $query): void
    {
        $bindings = self::statusBindings();

        $query->select('legal_documents.*')
            ->selectRaw(self::STATUS.' AS status', $bindings)
            ->selectRaw('COALESCE(alert_days, ?) AS effective_alert_days', [end($bindings)]);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function whereStatus(Builder $query, LegalDocumentStatus $status): void
    {
        $query->whereRaw(self::STATUS.' = ?', [...self::statusBindings(), $status->value]);
    }

    /**
     * @return array{string, string, int}
     */
    private static function statusBindings(): array
    {
        $today = app(BusinessCalendar::class)->today();

        return [$today, $today, (int) Setting::valuesOf(SettingGroup::General)['contract_alert_days']];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => LegalDocumentCategory::class,
            'parties' => 'array',
            'starts_on' => 'immutable_date:Y-m-d',
            'expires_on' => 'immutable_date:Y-m-d',
            'intentionally_expired_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'status' => LegalDocumentStatus::class,
        ];
    }
}
