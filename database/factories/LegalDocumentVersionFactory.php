<?php

namespace Database\Factories;

use App\Enums\LegalDocumentVersionKind;
use App\Enums\UploadPurpose;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Give it a document, as a new one has its first version already.
 *
 * @extends Factory<LegalDocumentVersion>
 */
class LegalDocumentVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'legal_document_id' => LegalDocument::factory(),
            'version' => 1,
            'kind' => LegalDocumentVersionKind::Initial,
            'reason' => fake()->sentence(),
            'file_upload_id' => Upload::factory()->state(['purpose' => UploadPurpose::LegalDocument]),
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
