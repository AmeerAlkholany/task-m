<?php

namespace App\Services;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TaskService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->tasks()->with('project:id,name,color')->getQuery();

        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'] ?? 'due_at');

        return $query->paginate($filters['per_page'] ?? 15);
    }

    public function create(User $user, array $data): Task
    {
        return DB::transaction(function () use ($user, $data): Task {
            $status = isset($data['status']) ? TaskStatus::from($data['status']) : TaskStatus::Todo;

            $task = $user->tasks()->make([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'priority' => isset($data['priority']) ? TaskPriority::from($data['priority']) : TaskPriority::Medium,
                'due_at' => $data['due_at'] ?? null,
                'project_id' => $data['project_id'] ?? null,
            ]);

            // completed_at is never filled from request input.
            $task->completed_at = $status === TaskStatus::Done ? now() : null;
            $task->save();

            return $task->load('project:id,name,color');
        });
    }

    /**
     * Find a task owned by the user, or fail with 404.
     */
    public function findForUser(User $user, int $taskId): Task
    {
        return $user->tasks()->with('project:id,name,color')->findOrFail($taskId);
    }

    public function update(Task $task, array $data): Task
    {
        return DB::transaction(function () use ($task, $data): Task {
            $task->fill($data);

            if (array_key_exists('status', $data)) {
                $newStatus = TaskStatus::from($data['status']);

                if ($newStatus === TaskStatus::Done && $task->completed_at === null) {
                    $task->completed_at = now();
                }

                if ($newStatus !== TaskStatus::Done) {
                    $task->completed_at = null;
                }
            }

            $task->save();

            return $task->load('project:id,name,color');
        });
    }

    public function delete(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            $task->delete();
        });
    }

    public function authorizeView(User $user, Task $task): void
    {
        Gate::forUser($user)->authorize('view', $task);
    }

    public function authorizeUpdate(User $user, Task $task): void
    {
        Gate::forUser($user)->authorize('update', $task);
    }

    public function authorizeDelete(User $user, Task $task): void
    {
        Gate::forUser($user)->authorize('delete', $task);
    }

    /**
     * @param  Builder<Task>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (isset($filters['project_id'])) {
            if ((int) $filters['project_id'] === 0) {
                $query->whereNull('project_id');
            } else {
                $query->where('project_id', (int) $filters['project_id']);
            }
        }

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        if (! empty($filters['due_from'])) {
            $query->where('due_at', '>=', $filters['due_from']);
        }

        if (! empty($filters['due_to'])) {
            $query->where('due_at', '<=', $filters['due_to']);
        }
    }

    /**
     * @param  Builder<Task>  $query
     */
    private function applySort(Builder $query, string $sort): void
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if ($column === 'priority') {
            // sort=-priority: high, medium, low. sort=priority: low, medium, high.
            $order = $direction === 'desc'
                ? "CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END"
                : "CASE priority WHEN 'low' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END";

            $query->orderByRaw($order);
        } elseif ($column === 'due_at') {
            // Null due dates always go last.
            $query->orderByRaw('due_at IS NULL')->orderBy('due_at', $direction);
        } else {
            $query->orderBy($column, $direction);
        }

        $query->orderBy('id');
    }
}
