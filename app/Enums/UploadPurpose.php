<?php

namespace App\Enums;

/**
 * The contract's `x-upload-limits`.
 */
enum UploadPurpose: string
{
    case VisitPhoto = 'visit_photo';
    case TaskAttachment = 'task_attachment';
    case DamagePhoto = 'damage_photo';
    case LegalDocument = 'legal_document';
    case Contract = 'contract';
    case InvestigationAttachment = 'investigation_attachment';
    case DisputeAttachment = 'dispute_attachment';
    case ItemImage = 'item_image';
    case SiteImage = 'site_image';
    case UserPhoto = 'user_photo';

    /**
     * The contract's `image/*`, without SVG: it can carry scripts.
     */
    private const array IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'];

    private const array WORD = ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

    private const array EXCEL = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    private const string PDF = 'application/pdf';

    /**
     * @return list<string>
     */
    public function allowedMimes(): array
    {
        return match ($this) {
            self::VisitPhoto, self::ItemImage, self::SiteImage => ['image/jpeg', 'image/png', 'image/webp'],
            self::UserPhoto => ['image/jpeg', 'image/png'],
            self::DamagePhoto => self::IMAGES,
            self::LegalDocument, self::Contract => [self::PDF, ...self::IMAGES],
            self::DisputeAttachment => [...self::IMAGES, self::PDF, ...self::WORD],
            self::TaskAttachment, self::InvestigationAttachment => [...self::IMAGES, self::PDF, ...self::WORD, ...self::EXCEL],
        };
    }

    public function maxMegabytes(): int
    {
        return match ($this) {
            self::LegalDocument, self::Contract => 20,
            self::ItemImage, self::SiteImage, self::UserPhoto => 5,
            default => 10,
        };
    }

    /**
     * How many files of this purpose one record may have, or null when the
     * contract sets no limit.
     */
    public function maxFilesPerRecord(): ?int
    {
        return match ($this) {
            self::DamagePhoto => 5,
            self::TaskAttachment, self::InvestigationAttachment, self::DisputeAttachment => 10,
            default => null,
        };
    }

    /**
     * Shown on the public website, so its link needs no signature.
     */
    public function isPublic(): bool
    {
        return $this === self::ItemImage || $this === self::SiteImage;
    }
}
