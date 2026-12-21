<?php

namespace Tests\Feature\Models\Concerns;

use App\Models\Concerns\ForbidsDeletion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ForbidsDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_operation_record_survives_a_delete_attempt(): void
    {
        $operation = new class extends Model
        {
            use ForbidsDeletion;

            protected $table = 'users';
        };
        $record = $operation->newQuery()->findOrFail(User::factory()->create()->id);

        try {
            $record->delete();
            $this->fail('The record was deleted.');
        } catch (LogicException) {
            $this->assertDatabaseHas('users', ['id' => $record->getKey()]);
        }
    }
}
