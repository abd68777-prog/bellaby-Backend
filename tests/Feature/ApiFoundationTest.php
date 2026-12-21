<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_requests_receive_a_json_401(): void
    {
        $this->get('/api/v1/user')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_the_suite_never_runs_on_the_development_database(): void
    {
        $this->assertStringStartsWith('bellaby_testing', DB::connection()->getDatabaseName());
    }
}
