<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListProjectsRequest;
use App\Http\Requests\Api\V1\StoreProjectRequest;
use App\Http\Requests\Api\V1\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Services\ProjectService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function __construct(private readonly ProjectService $projectService) {}

    public function index(ListProjectsRequest $request): JsonResponse
    {
        $projects = $this->projectService->list($request->user(), $request->filters());

        return ApiResponse::paginated(
            ProjectResource::collection($projects->items())->resolve(),
            $projects,
            'Projects retrieved.',
        );
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $this->projectService->create($request->user(), $request->validated());

        return ApiResponse::success(new ProjectResource($project), 'Project created.', 201);
    }

    public function show(Request $request, int $project): JsonResponse
    {
        $model = $this->projectService->findForUser($request->user(), $project);
        $this->projectService->authorizeView($request->user(), $model);

        return ApiResponse::success(new ProjectResource($model), 'Project retrieved.');
    }

    public function update(UpdateProjectRequest $request, int $project): JsonResponse
    {
        $model = $this->projectService->findForUser($request->user(), $project);
        $this->projectService->authorizeUpdate($request->user(), $model);

        $updated = $this->projectService->update($model, $request->validated());

        return ApiResponse::success(new ProjectResource($updated), 'Project updated.');
    }

    public function destroy(Request $request, int $project): JsonResponse
    {
        $model = $this->projectService->findForUser($request->user(), $project);
        $this->projectService->authorizeDelete($request->user(), $model);

        $this->projectService->delete($model);

        return ApiResponse::success(null, 'Project deleted.');
    }
}
