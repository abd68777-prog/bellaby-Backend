<?php

namespace App\Alerts;

use App\Enums\LegalDocumentStatus;
use App\Enums\NotificationType;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * Documents that came within their alert days, told to the legal department
 * once for each last day they have.
 */
final readonly class LegalDocumentExpiringAlert implements ScheduledAlert
{
    public function type(): NotificationType
    {
        return NotificationType::LegalDocumentExpiring;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $legal = User::permission(LegalDocument::MANAGE)->whereNull('deactivated_at')->get();

        foreach (LegalDocument::query()->whereStatus(LegalDocumentStatus::Expiring)->orderBy('expires_on')->orderBy('id')->get() as $document) {
            $lastDay = (string) $document->expires_on?->toDateString();

            yield new DueAlert($document->id, "{$document->title}: {$lastDay}", $legal, $lastDay);
        }
    }
}
