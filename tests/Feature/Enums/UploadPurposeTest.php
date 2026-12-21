<?php

namespace Tests\Feature\Enums;

use App\Enums\UploadPurpose;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class UploadPurposeTest extends TestCase
{
    public function test_every_purpose_has_the_contracts_limits(): void
    {
        $limits = Yaml::parseFile(base_path('docs/openapi.yml'))['paths']['/uploads']['post']['x-upload-limits'];

        $this->assertEqualsCanonicalizing(array_keys($limits), array_column(UploadPurpose::cases(), 'value'));

        foreach ($limits as $value => $limit) {
            $purpose = UploadPurpose::from($value);

            $this->assertSame($limit['max_mb'], $purpose->maxMegabytes(), $value);
            $this->assertSame($limit['max_files_per_record'] ?? null, $purpose->maxFilesPerRecord(), $value);
            $this->assertEqualsCanonicalizing($this->concreteMimes($limit['mime']), $purpose->allowedMimes(), $value);
        }
    }

    /**
     * @param  list<string>  $names  As the contract writes them: `image/*`, `word`, ...
     * @return list<string>
     */
    private function concreteMimes(array $names): array
    {
        return array_merge(...array_map(fn (string $name): array => match ($name) {
            'image/*' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'],
            'word' => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'excel' => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            default => [$name],
        }, $names));
    }
}
