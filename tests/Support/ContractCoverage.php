<?php

namespace Tests\Support;

/**
 * Which operations of the contract have a test that got a successful, matching
 * response. The parallel test processes write a file each.
 */
final readonly class ContractCoverage
{
    public function __construct(private string $directory) {}

    public static function ofTheTestRun(): self
    {
        return new self(dirname(__DIR__, 2).'/storage/framework/testing/contract-coverage');
    }

    public function record(string $operationName): void
    {
        if (! is_dir($this->directory)) {
            @mkdir($this->directory, recursive: true);
        }

        file_put_contents($this->directory.'/'.getmypid().'.txt', $operationName."\n", FILE_APPEND);
    }

    public function clear(): void
    {
        array_map(unlink(...), $this->files());
    }

    /**
     * @param  array<string, bool>  $operations  Every operation of the contract, and whether it is built.
     * @return array{passes: bool, text: string}
     */
    public function report(array $operations, float $minimum = 0): array
    {
        $recorded = array_merge([], ...array_map(fn (string $file): array => file($file, FILE_IGNORE_NEW_LINES) ?: [], $this->files()));
        $covered = array_intersect(array_keys($operations), $recorded);
        $untested = array_diff(array_keys(array_filter($operations)), $covered);
        $percent = floor(count($covered) / max(1, count($operations)) * 1000) / 10;

        $lines = [
            sprintf('Contract coverage: %d of %d operations (%s%%), %d built.', count($covered), count($operations), $percent, count(array_filter($operations))),
        ];

        if ($untested !== []) {
            array_push($lines, 'Built without a test that gets a successful response:', ...array_map(fn (string $name): string => "  {$name}", $untested));
        }

        if ($percent < $minimum) {
            $lines[] = "Below the minimum of {$minimum}%.";
        }

        return ['passes' => $untested === [] && $percent >= $minimum, 'text' => implode("\n", $lines)."\n"];
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return glob($this->directory.'/*.txt') ?: [];
    }
}
