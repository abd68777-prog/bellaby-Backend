<?php

namespace App\Models;

use App\Enums\SiteMessageStatus;
use App\Enums\SiteMessageType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\SiteMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a visitor wrote from the website.
 *
 * @property int $id
 * @property string $name
 * @property string $phone As the visitor wrote it.
 * @property SiteMessageType $type
 * @property string $message
 * @property SiteMessageStatus $status
 * @property ?int $handled_by
 * @property ?CarbonImmutable $handled_at
 * @property ?string $handling_note
 * @property CarbonImmutable $created_at
 * @property ?User $handler
 */
#[Fillable(['name', 'phone', 'type', 'message', 'status', 'handled_by', 'handled_at', 'handling_note', 'created_at'])]
class SiteMessage extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<SiteMessageFactory> */
    use HasFactory;

    public const string VIEW = 'site_messages.view';

    public const string HANDLE = 'site_messages.handle';

    public const string VIEW_COMPLAINTS = 'complaints.view';

    public $timestamps = false;

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * Without who wrote it and what: monitoring reads the log, and of the
     * messages the complaints alone.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['status']);
    }

    /**
     * Whoever has `complaints.view` alone sees nothing else.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->checkPermissionTo(self::VIEW) && $viewer->checkPermissionTo(self::VIEW_COMPLAINTS)) {
            $query->where('type', SiteMessageType::Complaint);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SiteMessageType::class,
            'status' => SiteMessageStatus::class,
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
