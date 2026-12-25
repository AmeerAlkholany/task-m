<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListProjectsRequest extends FormRequest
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
            'is_archived' => ['sometimes', 'in:true,false,1,0'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'string', 'in:name,-name,created_at,-created_at'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{is_archived: bool, search?: string|null, sort?: string, per_page: int}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'is_archived' => $this->boolean('is_archived', false),
            'search' => $validated['search'] ?? null,
            'sort' => $validated['sort'] ?? 'name',
            'per_page' => (int) ($validated['per_page'] ?? 15),
        ];
    }
}
