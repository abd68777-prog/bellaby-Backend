<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use App\Models\Investigation;

/**
 * The files whose every view goes to the access log.
 */
enum ConfidentialEntity: string
{
    use HasOptions;

    case Investigation = 'investigation';
    case Dispute = 'dispute';
    case LegalDocument = 'legal_document';
    case Contract = 'contract';

    public function label(): string
    {
        return match ($this) {
            self::Investigation => 'ملف تحقيق',
            self::Dispute => 'نزاع',
            self::LegalDocument => 'وثيقة قانونية',
            self::Contract => 'عقد موظف',
        };
    }

    /**
     * What opening such a file takes.
     */
    public function permission(): string
    {
        return match ($this) {
            self::Investigation => Investigation::VIEW,
            self::Dispute => 'disputes.view',
            self::LegalDocument => 'legal.view',
            self::Contract => 'contracts.manage',
        };
    }
}
