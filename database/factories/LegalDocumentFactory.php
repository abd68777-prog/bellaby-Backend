<?php

namespace Database\Factories;

use App\Enums\LegalDocumentCategory;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A document with its first version, and no last day.
 *
 * @extends Factory<LegalDocument>
 */
class LegalDocumentFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(fn (LegalDocument $document) => LegalDocumentVersion::factory()->create([
            'legal_document_id' => $document->id,
            ...$document->only(['starts_on', 'expires_on', 'created_by', 'created_at']),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'category' => LegalDocumentCategory::License,
            'parties' => [],
            'version' => 1,
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }

    public function intentionallyExpired(): static
    {
        return $this->state([
            'intentional_expiry_reason' => fake()->sentence(),
            'intentionally_expired_at' => now(),
            'intentionally_expired_by' => User::factory(),
        ]);
    }
}
