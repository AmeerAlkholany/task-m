<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectService
{
    /**
     * @param  array{is_archived: bool, search?: string|null, sort?: string, per_page: int}  $filters
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->projects()
            ->withCount('tasks')
            ->where('is_archived', $filters['is_archived']);

        if (! empty($filters['search'])) {
            $query->where('name', 'like', '%'.$filters['search'].'%');
        }

        $sort = $filters['sort'] ?? 'name';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        $query->orderBy($column, $direction)->orderBy('id');

        return $query->paginate($filters['per_page'] ?? 15);
    }

    public function create(User $user, array $data): Project
    {
        return DB::transaction(function () use ($user, $data): Project {
            $project = $user->projects()->create($data);

            return $project->loadCount('tasks');
        });
    }

    /**
     * Find a project owned by the user, or fail with 404.
     */
    public function findForUser(User $user, int $projectId): Project
    {
        return $user->projects()->withCount('tasks')->findOrFail($projectId);
    }

    public function update(Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data): Project {
            $project->fill($data);
            $project->save();

            return $project->loadCount('tasks');
        });
    }

    public function delete(Project $project): void
    {
        DB::transaction(function () use ($project): void {
            // Tasks stay. The foreign key sets project_id to NULL.
            $project->delete();
        });
    }

    public function authorizeView(User $user, Project $project): void
    {
        Gate::forUser($user)->authorize('view', $project);
    }

    public function authorizeUpdate(User $user, Project $project): void
    {
        Gate::forUser($user)->authorize('update', $project);
    }

    public function authorizeDelete(User $user, Project $project): void
    {
        Gate::forUser($user)->authorize('delete', $project);
    }
}
