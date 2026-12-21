<?php

namespace Tests\Feature\Enums;

use App\Enums\ErrorCode;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class ContractEnumsTest extends TestCase
{
    /**
     * @return array<string, array<string, mixed>>
     */
    private function schemas(): array
    {
        return Yaml::parseFile(base_path('docs/openapi.yml'))['components']['schemas'];
    }

    public function test_shared_enums_have_the_contracts_values_and_labels(): void
    {
        $checked = 0;

        foreach ($this->schemas() as $name => $schema) {
            $isUppercaseEnum = isset($schema['enum'], $schema['x-enum-labels'])
                && $schema['enum'] === array_map(strtoupper(...), $schema['enum']);

            if (! $isUppercaseEnum) {
                continue;
            }

            $expected = array_map(
                fn (string $value): array => ['value' => $value, 'label' => $schema['x-enum-labels'][$value]],
                $schema['enum'],
            );

            $this->assertSame($expected, ("App\\Enums\\{$name}")::options(), $name);
            $checked++;
        }

        $this->assertSame(37, $checked);
    }

    public function test_error_codes_have_the_contracts_statuses_and_an_arabic_message(): void
    {
        $schema = $this->schemas()['ErrorCode'];

        $this->assertSame($schema['enum'], array_column(ErrorCode::cases(), 'value'));

        foreach ($schema['x-http'] as $code => $status) {
            $errorCode = ErrorCode::from($code);

            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $errorCode->message(), $code);

            if ($status !== 'sync') {
                $this->assertContains((string) $errorCode->status(), explode('/', $status), $code);
            }
        }
    }
}
