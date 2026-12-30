<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\SaveTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\DecideTaskSubmissionRequest;
use App\Http\Requests\Tasks\ListTasksRequest;
use App\Http\Requests\Tasks\ReassignTaskRequest;
use App\Http\Requests\Tasks\ResolveTaskRequest;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\SubmitTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskController extends Controller
{
    public function index(ListTasksRequest $request): AnonymousResourceCollection
    {
        $tasks = $request->applyFilters(Task::query())->with(Task::RELATIONS);

        return TaskResource::collection($request->paginate($tasks));
    }

    public function store(StoreTaskRequest $request, SaveTask $tasks, #[CurrentUser] User $user): JsonResponse
    {
        return $this->resource($tasks->create($user, $request->validated()))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $user): TaskResource
    {
        return $this->resource($this->find($id, $user));
    }

    public function start(int $id, SaveTask $tasks, #[CurrentUser] User $user): TaskResource
    {
        return $this->resource($tasks->start($user, $this->find($id, $user)));
    }

    public function submit(int $id, SubmitTaskRequest $request, SaveTask $tasks, #[CurrentUser] User $user): TaskResource
    {
        return $this->resource($tasks->submit($user, $this->find($id, $user), $request->validated()));
    }

    public function decide(int $id, int $submissionId, DecideTaskSubmissionRequest $request, SaveTask $tasks, #[CurrentUser] User $user): TaskResource
    {
        $task = $this->find($id, $user);

        return $this->resource($tasks->decide($user, $task, $task->submissions()->findOrFail($submissionId), $request->validated()));
    }

    public function reassign(int $id, ReassignTaskRequest $request, SaveTask $tasks, #[CurrentUser] User $user): TaskResource
    {
        return $this->resource($tasks->reassign($user, $this->find($id, $user), $request->validated()));
    }

    /**
     * Any task is found: one that is not overdue is refused as such.
     */
    public function resolve(int $id, ResolveTaskRequest $request, SaveTask $tasks, #[CurrentUser] User $user): TaskResource
    {
        return $this->resource($tasks->resolve($user, Task::query()->findOrFail($id), $request->validated()));
    }

    private function find(int $id, User $viewer): Task
    {
        return Task::query()->visibleTo($viewer)->findOrFail($id);
    }

    /**
     * Read again: a step leaves behind relations that it has changed.
     */
    private function resource(Task $task): TaskResource
    {
        return new TaskResource(Task::query()->with(Task::RELATIONS)->findOrFail($task->id));
    }
}
