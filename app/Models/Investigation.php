<?php

namespace App\Models;

use App\Enums\InvestigationStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\InvestigationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A confidential file on what someone may have done.
 *
 * @property int $id
 * @property int $subject_user_id Whom it is about.
 * @property ?int $opened_from_flag_id Null when it was opened directly.
 * @property string $title
 * @property InvestigationStatus $status
 * @property int $opened_by
 * @property CarbonImmutable $created_at
 * @property User $subject
 */
#[Fillable(['subject_user_id', 'opened_from_flag_id', 'title', 'status', 'opened_by'])]
class Investigation extends Model
{
    use Auditable;

    /** @use HasFactory<InvestigationFactory> */
    use HasFactory;

    /**
     * The permission that knowing of one takes.
     */
    public const string VIEW = 'investigations.view';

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
     * Without the title, which may tell what the file is about.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['subject_user_id', 'opened_from_flag_id', 'status']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvestigationStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
