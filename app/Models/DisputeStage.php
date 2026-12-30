<?php

namespace App\Models;

use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\DisputeStageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A completed stage of a legal file. It is not changed afterwards.
 *
 * @property int $id
 * @property int $dispute_id
 * @property int $stage From 1 to 7.
 * @property string $summary The recommendation at the sixth.
 * @property int $done_by
 * @property CarbonImmutable $done_at
 * @property User $doer
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['dispute_id', 'stage', 'summary', 'done_by', 'done_at'])]
class DisputeStage extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<DisputeStageFactory> */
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
        return $this->belongsToMany(Upload::class, 'dispute_stage_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['done_at' => 'immutable_datetime'];
    }
}
