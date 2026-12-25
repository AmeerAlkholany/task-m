<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'project_id' => ['sometimes', 'integer', 'min:0'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'due_from' => ['sometimes', 'nullable', 'date'],
            'due_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:due_from'],
            'sort' => [
                'sometimes',
                'string',
                'in:due_at,-due_at,created_at,-created_at,updated_at,-updated_at,priority,-priority',
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'status' => $validated['status'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'project_id' => isset($validated['project_id']) ? (int) $validated['project_id'] : null,
            'search' => $validated['search'] ?? null,
            'due_from' => $validated['due_from'] ?? null,
            'due_to' => $validated['due_to'] ?? null,
            'sort' => $validated['sort'] ?? 'due_at',
            'per_page' => (int) ($validated['per_page'] ?? 15),
        ];
    }
}
