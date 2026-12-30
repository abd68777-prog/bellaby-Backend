<?php

namespace App\Models;

use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\InvestigationStageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A completed stage of an investigation. It is not changed afterwards.
 *
 * @property int $id
 * @property int $investigation_id
 * @property int $stage From 1 to 7.
 * @property string $summary The proposed action at the last stage.
 * @property ?array<string, mixed> $fields What only this stage asks for.
 * @property int $done_by
 * @property CarbonImmutable $done_at
 * @property User $doer
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['investigation_id', 'stage', 'summary', 'fields', 'done_by', 'done_at'])]
class InvestigationStage extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<InvestigationStageFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<User, $this>
     */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /**
     * @return BelongsToMany<Upload, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'investigation_stage_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'done_at' => 'immutable_datetime',
        ];
    }
}
