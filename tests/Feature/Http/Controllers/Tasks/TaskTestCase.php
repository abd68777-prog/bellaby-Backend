<?php

namespace Tests\Feature\Http\Controllers\Tasks;

use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Enums\UploadPurpose;
use App\Models\Delegation;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * Today is Wednesday 2027-03-10. The supervisor leads two representatives and
 * is led by the executive.
 */
abstract class TaskTestCase extends TestCase
{
    use RefreshDatabase;

    protected const string URL = '/api/v1/tasks';

    protected User $executive;

    protected User $supervisor;

    protected User $rep;

    protected User $otherRep;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        Storage::fake('local');
        $this->executive = $this->person(SystemRole::Executive, 'رنا');
        $this->supervisor = $this->person(SystemRole::Supervisor, 'مازن', $this->executive);
        $this->rep = $this->person(SystemRole::Rep, 'سامر', $this->supervisor);
        $this->otherRep = $this->person(SystemRole::Rep, 'هدى', $this->supervisor);
        $this->signIn($this->supervisor);
    }

    protected function person(SystemRole $role, string $name, ?User $manager = null): User
    {
        $factory = $role === SystemRole::Rep ? User::factory()->rep() : User::factory();

        return $factory->withRole($role)->create(['name' => $name, 'manager_id' => $manager?->id]);
    }

    protected function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, $user->hasRole(SystemRole::Rep) ? 'rep' : 'clerk');
    }

    /**
     * From the supervisor to the first representative, due in three days.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function task(array $attributes = []): Task
    {
        return Task::factory()->create(['assigned_by' => $this->supervisor->id, 'assignee_id' => $this->rep->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function overdueTask(array $attributes = []): Task
    {
        return $this->task(['due_at' => '2027-03-09 20:59:00', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function submittedTask(array $attributes = []): Task
    {
        $task = $this->task(['status' => TaskStatus::Submitted, ...$attributes]);
        TaskSubmission::factory()->for($task)->create(['submitted_by' => $task->assignee_id]);

        return $task;
    }

    protected function fileOf(User $owner, UploadPurpose $purpose = UploadPurpose::TaskAttachment): Upload
    {
        return Upload::factory()->create(['user_id' => $owner->id, 'purpose' => $purpose]);
    }

    protected function delegateTo(User $user): void
    {
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $user->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
    }

    protected function assertTold(User $user, NotificationType $type, Task $task): void
    {
        Notification::assertSentTo($user, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === $type && $sent->refId === $task->id && $sent->body === $task->title);
    }
}
