<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingDatabaseTest extends TestCase
{
    public function test_the_suite_never_runs_on_the_development_database(): void
    {
        $this->assertStringStartsWith('bellaby_testing', DB::connection()->getDatabaseName());
    }
}
