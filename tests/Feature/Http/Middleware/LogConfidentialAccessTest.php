<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\ConfidentialEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\Fixtures\AuditedAgent;
use Tests\TestCase;

class LogConfidentialAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_view_of_a_confidential_file_is_logged(): void
    {
        Route::middleware(['api', 'auth:clerk', 'log-access'])
            ->get('/api/v1/access-test/{file}', fn (AuditedAgent $file) => ['id' => $file->id]);
        $file = AuditedAgent::query()->create(['name' => 'Missing stock']);
        $user = User::factory()->create();
        $this->freezeSecond();

        $this->actingAs($user)->get("/api/v1/access-test/{$file->id}")->assertOk();
        $this->actingAs($user)->get("/api/v1/access-test/{$file->id}")->assertOk();

        $this->assertDatabaseCount('access_logs', 2);
        $this->assertDatabaseHas('access_logs', [
            'user_id' => $user->id,
            'entity_type' => ConfidentialEntity::Investigation,
            'entity_id' => $file->id,
            'entity_title' => 'Missing stock',
            'viewed_at' => now(),
        ]);
    }

    public function test_a_file_that_was_not_shown_is_not_logged(): void
    {
        Route::middleware(['api', 'auth:clerk', 'log-access'])
            ->get('/api/v1/access-test/{file}', fn (AuditedAgent $file) => abort(403));
        $file = AuditedAgent::query()->create(['name' => 'Missing stock']);

        $this->actingAs(User::factory()->create())->get("/api/v1/access-test/{$file->id}")->assertForbidden();
        $this->get('/api/v1/access-test/999999')->assertNotFound();

        $this->assertDatabaseEmpty('access_logs');
    }

    public function test_a_file_whose_view_cannot_be_logged_receives_a_500_without_its_content(): void
    {
        Route::middleware(['api', 'auth:clerk', 'log-access'])
            ->get('/api/v1/access-test/{id}', fn (int $id) => ['secret' => 'Missing stock']);

        $this->actingAs(User::factory()->create())
            ->get('/api/v1/access-test/1')
            ->assertInternalServerError()
            ->assertJsonMissingPath('secret');
    }

    public function test_the_confidential_pages_of_the_contract_log_their_views(): void
    {
        foreach (['/investigations/1', '/disputes/1'] as $path) {
            $route = Route::getRoutes()->match(Request::create('/api/v1'.$path));

            $this->assertContains('log-access', $route->gatherMiddleware(), $path);
        }
    }

    public function test_the_logged_types_are_the_contracts(): void
    {
        $parameters = Yaml::parseFile(base_path('docs/openapi.yml'))['paths']['/access-logs']['get']['parameters'];

        $this->assertSame(
            array_column($parameters, null, 'name')['entity_type']['schema']['enum'],
            array_column(ConfidentialEntity::cases(), 'value'),
        );
    }
}
