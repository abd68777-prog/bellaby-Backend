<?php

namespace Tests\Feature\Routing;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_a_browser_may_read_the_wait_time_and_the_file_name_on_a_401(): void
    {
        $response = $this->getJson('/api/v1/me', ['Origin' => 'http://localhost:3000']);

        $response->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After, Content-Disposition');
    }
}
