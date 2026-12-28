<?php

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Tests\Support\ContractCoverage;

class ContractCoverageTest extends TestCase
{
    private string $directory;

    private ContractCoverage $coverage;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/contract-coverage-'.uniqid();
        $this->coverage = new ContractCoverage($this->directory);
        $this->coverage->record('GET /a');

        // Another test process.
        file_put_contents($this->directory.'/other.txt', "GET /a\nGET /b\n");
    }

    protected function tearDown(): void
    {
        $this->coverage->clear();
        rmdir($this->directory);
    }

    public function test_the_files_of_all_processes_are_counted_once(): void
    {
        $report = $this->coverage->report(['GET /a' => true, 'GET /b' => true, 'GET /c' => false]);

        $this->assertTrue($report['passes']);
        $this->assertSame("Contract coverage: 2 of 3 operations (66.6%), 2 built.\n", $report['text']);
    }

    public function test_a_built_operation_without_a_test_fails(): void
    {
        $report = $this->coverage->report(['GET /a' => true, 'GET /b' => true, 'GET /c' => true]);

        $this->assertFalse($report['passes']);
        $this->assertStringEndsWith("  GET /c\n", $report['text']);
    }

    public function test_the_minimum_counts_unbuilt_operations(): void
    {
        $this->assertFalse($this->coverage->report(['GET /a' => true, 'GET /b' => true, 'GET /c' => false], 100)['passes']);
        $this->assertTrue($this->coverage->report(['GET /a' => true, 'GET /b' => true], 100)['passes']);
    }

    public function test_clearing_forgets_the_last_run(): void
    {
        $this->coverage->clear();

        $this->assertFalse($this->coverage->report(['GET /a' => true])['passes']);
    }
}
