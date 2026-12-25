<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListTasksRequest;
use App\Http\Requests\Api\V1\StoreTaskRequest;
use App\Http\Requests\Api\V1\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Services\TaskService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $taskService) {}

    public function index(ListTasksRequest $request): JsonResponse
    {
        $tasks = $this->taskService->list($request->user(), $request->filters());

        return ApiResponse::paginated(
            TaskResource::collection($tasks->items())->resolve(),
            $tasks,
            'Tasks retrieved.',
        );
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->taskService->create($request->user(), $request->validated());

        return ApiResponse::success(new TaskResource($task), 'Task created.', 201);
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $model = $this->taskService->findForUser($request->user(), $task);
        $this->taskService->authorizeView($request->user(), $model);

        return ApiResponse::success(new TaskResource($model), 'Task retrieved.');
    }

    public function update(UpdateTaskRequest $request, int $task): JsonResponse
    {
        $model = $this->taskService->findForUser($request->user(), $task);
        $this->taskService->authorizeUpdate($request->user(), $model);

        $updated = $this->taskService->update($model, $request->validated());

        return ApiResponse::success(new TaskResource($updated), 'Task updated.');
    }

    public function destroy(Request $request, int $task): JsonResponse
    {
        $model = $this->taskService->findForUser($request->user(), $task);
        $this->taskService->authorizeDelete($request->user(), $model);

        $this->taskService->delete($model);

        return ApiResponse::success(null, 'Task deleted.');
    }
}
