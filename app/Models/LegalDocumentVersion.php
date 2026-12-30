<?php

namespace App\Models;

use App\Enums\LegalDocumentVersionKind;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\LegalDocumentVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a legal document was from some day on. It is not changed afterwards.
 *
 * @property int $id
 * @property int $legal_document_id
 * @property int $version From 1.
 * @property LegalDocumentVersionKind $kind
 * @property string $reason
 * @property string $file_upload_id
 * @property ?CarbonImmutable $starts_on
 * @property ?CarbonImmutable $expires_on
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property LegalDocument $document
 * @property Upload $file
 * @property User $creator
 */
#[Fillable(['legal_document_id', 'version', 'kind', 'reason', 'file_upload_id', 'starts_on', 'expires_on', 'created_by', 'created_at'])]
class LegalDocumentVersion extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<LegalDocumentVersionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<LegalDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'file_upload_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LegalDocumentVersionKind::class,
            'starts_on' => 'immutable_date:Y-m-d',
            'expires_on' => 'immutable_date:Y-m-d',
            'created_at' => 'immutable_datetime',
        ];
    }
}
