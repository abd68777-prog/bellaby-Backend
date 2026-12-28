<?php

namespace App\Models;

use App\Enums\LocationType;
use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use Database\Factories\DamageReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stock reported damaged in a warehouse or at an agent's. Written by
 * `App\Actions\SaveDamageReport`.
 *
 * @property int $id
 * @property int $location_id
 * @property ReturnStatus $status
 * @property int $reason_id
 * @property ?string $note
 * @property int $created_by
 * @property Carbon $created_at
 * @property ?Responsibility $responsibility
 * @property ?string $decision_reason
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property ?int $on_behalf_of_id
 * @property Location $location
 * @property ListEntry $reason
 * @property User $creator
 * @property ?User $decider
 * @property ?User $onBehalfOf
 * @property Collection<int, DamageReportLine> $lines
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['location_id', 'status', 'reason_id', 'note', 'created_by', 'created_at', 'responsibility', 'decision_reason', 'decided_by', 'decided_at', 'on_behalf_of_id'])]
class DamageReport extends Model
{
    use Auditable;

    /** @use HasFactory<DamageReportFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * What `App\Http\Resources\DamageReportResource` reads.
     */
    public const array RELATIONS = ['location.user', 'location.agent', 'reason', 'creator', 'decider', 'onBehalfOf', 'lines.batch.item', 'attachments'];

    public function reference(): string
    {
        return sprintf('DMG-%06d', $this->id);
    }

    /**
     * The reports of the places the viewer sees, so an agent those of their
     * store; logistics only those of the warehouses.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $places = Location::query()->visibleTo($viewer);

        if ($viewer->hasRole(SystemRole::Logistics) && ! $viewer->checkPermissionTo('returns.decide')) {
            $places->where('locations.type', LocationType::Warehouse);
        }

        $query->whereIn('damage_reports.location_id', $places->select('locations.id'));
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'reason_id');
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
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return HasMany<DamageReportLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DamageReportLine::class)->orderBy('id');
    }

    /**
     * Its photos.
     *
     * @return BelongsToMany<Upload, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'damage_report_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['location_id', 'status', 'reason_id', 'note', 'responsibility', 'decision_reason', 'decided_at']),
            'lines' => $this->lines->map(fn (DamageReportLine $line): array => $line->only(['batch_id', 'quantity']))->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'status' => ReturnStatus::class,
            'reason_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'responsibility' => Responsibility::class,
            'decided_at' => 'datetime',
        ];
    }
}
