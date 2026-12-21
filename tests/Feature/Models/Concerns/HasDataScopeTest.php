<?php

namespace Tests\Feature\Models\Concerns;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\ScopedDevice;
use Tests\TestCase;

class HasDataScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:rep'])
            ->get('/api/v1/scope-test/{device}', fn (ScopedDevice $device) => ['id' => $device->id]);
        Route::middleware('api')
            ->get('/api/v1/unprotected-scope-test/{device}', fn (ScopedDevice $device) => ['id' => $device->id]);
    }

    public function test_a_record_outside_the_users_scope_receives_a_404(): void
    {
        [$own, $other] = Device::factory()->count(2)->create();

        $this->actingAs($own->user, 'rep');

        $this->get("/api/v1/scope-test/{$own->id}")->assertOk()->assertExactJson(['id' => $own->id]);
        $this->get("/api/v1/scope-test/{$other->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->assertSame([$own->id], ScopedDevice::query()->visibleTo($own->user)->pluck('id')->all());
    }

    public function test_a_route_that_forgot_its_guard_receives_a_404(): void
    {
        $this->get('/api/v1/unprotected-scope-test/'.Device::factory()->create()->id)->assertNotFound();
    }
}
