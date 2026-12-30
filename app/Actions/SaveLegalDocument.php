<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\LegalDocumentStatus;
use App\Enums\LegalDocumentVersionKind;
use App\Exceptions\ApiException;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the legal documents. Each change locks the document first, so that two
 * versions do not take the same number.
 */
final readonly class SaveLegalDocument
{
    private const string FIRST_VERSION = 'النسخة الأولى';

    /**
     * @param  array{title: string, category: string, file_upload_id: string, parties?: ?list<string>, starts_on?: ?string, expires_on?: ?string, alert_days?: int|string|null}  $data  Validated.
     */
    public function create(User $user, array $data): LegalDocument
    {
        return DB::transaction(function () use ($user, $data): LegalDocument {
            $document = LegalDocument::query()->create([
                ...Arr::except($data, 'file_upload_id'),
                'parties' => $data['parties'] ?? [],
                'version' => 1,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);
            $this->record($user, $document, LegalDocumentVersionKind::Initial, self::FIRST_VERSION, $data['file_upload_id']);
            $document->recordAudit(AuditAction::LegalDocumentCreate, after: $document->auditSnapshot());

            return $document;
        });
    }

    /**
     * What a new version does not carry. The log says which fields changed, and
     * not what the title and the parties were.
     *
     * @param  array{title?: string, category?: string, parties?: ?list<string>, alert_days?: int|string|null}  $data  Validated.
     */
    public function update(LegalDocument $document, array $data): LegalDocument
    {
        return DB::transaction(function () use ($document, $data): LegalDocument {
            $document = $this->lock($document);
            $before = $document->only(['category', 'alert_days']);
            $document->fill(array_key_exists('parties', $data) ? [...$data, 'parties' => $data['parties'] ?? []] : $data);
            $changed = array_keys($document->getDirty());

            if ($changed !== []) {
                $document->save();
                $document->recordAudit(
                    AuditAction::LegalDocumentUpdate,
                    Arr::only($before, $changed),
                    [...$document->only(array_intersect(array_keys($before), $changed)), 'changed_fields' => $changed],
                );
            }

            return $document;
        });
    }

    /**
     * Without a kind, one with a new last day is a renewal.
     *
     * @param  array{reason: string, file_upload_id: string, kind?: ?string, starts_on?: ?string, expires_on?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was left to expire.
     * @throws ValidationException When a renewal keeps the last day, or ends before it starts.
     */
    public function addVersion(User $user, LegalDocument $document, array $data): LegalDocument
    {
        return DB::transaction(function () use ($user, $document, $data): LegalDocument {
            $document = $this->lock($document);

            if ($document->intentionally_expired_at !== null) {
                throw new ApiException(ErrorCode::InvalidStatus);
            }

            $expiresOn = $data['expires_on'] ?? null;
            $dates = [];

            if ($expiresOn !== null) {
                $startsOn = $data['starts_on'] ?? $document->starts_on?->toDateString();

                if ($expiresOn === $document->expires_on?->toDateString()) {
                    throw ValidationException::withMessages(['expires_on' => __('validation.renewal_same_day')]);
                }

                if ($startsOn !== null && $expiresOn < $startsOn) {
                    throw ValidationException::withMessages(['expires_on' => __('validation.renewal_before_start')]);
                }

                $dates = ['starts_on' => $startsOn, 'expires_on' => $expiresOn];
            }

            $document->audited(AuditAction::LegalDocumentAddVersion, function () use ($user, $document, $data, $dates): void {
                $document->update([...$dates, 'version' => $document->version + 1]);
                $kind = $dates === [] ? LegalDocumentVersionKind::Amendment : LegalDocumentVersionKind::Renewal;
                $this->record($user, $document, $kind, $data['reason'], $data['file_upload_id']);
            });

            return $document;
        });
    }

    /**
     * The company will not renew it. It leaves the documents in force at once.
     *
     * @throws ApiException When it has expired, or was marked already.
     */
    public function markIntentionalExpiry(User $user, LegalDocument $document, string $reason): LegalDocument
    {
        return DB::transaction(function () use ($user, $document, $reason): LegalDocument {
            $document = $this->lock($document);

            match ($document->currentStatus()) {
                LegalDocumentStatus::Expired => throw new ApiException(ErrorCode::AlreadyExpired),
                LegalDocumentStatus::IntentionallyExpired => throw new ApiException(ErrorCode::InvalidStatus),
                default => null,
            };

            $document->audited(AuditAction::LegalDocumentMarkIntentionalExpiry, fn () => $document->update([
                'intentional_expiry_reason' => $reason,
                'intentionally_expired_at' => now(),
                'intentionally_expired_by' => $user->id,
            ]));

            return $document;
        });
    }

    private function lock(LegalDocument $document): LegalDocument
    {
        return LegalDocument::query()->lockForUpdate()->findOrFail($document->id);
    }

    /**
     * Keeps the document as it is now as its current version.
     */
    private function record(User $user, LegalDocument $document, LegalDocumentVersionKind $kind, string $reason, string $fileUploadId): void
    {
        $document->versions()->create([
            ...$document->only(['version', 'starts_on', 'expires_on']),
            'kind' => $kind,
            'reason' => $reason,
            'file_upload_id' => $fileUploadId,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);
    }
}
