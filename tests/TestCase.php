<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ChecksContract;

abstract class TestCase extends BaseTestCase
{
    use ChecksContract;

    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach a real service, whatever .env holds.
        Http::preventStrayRequests();
    }

    /**
     * @param  Response  $response
     * @param  Request  $request
     * @return TestResponse<Response>
     */
    protected function createTestResponse($response, $request): TestResponse
    {
        $this->checkContract($request, $response);

        return parent::createTestResponse($response, $request);
    }
}
