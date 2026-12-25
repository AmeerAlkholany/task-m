<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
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
        $projectId = (int) $this->route('project');

        return [
            'name' => [
                'sometimes',
                'string',
                'max:100',
                Rule::unique('projects', 'name')
                    ->where('user_id', $this->user()->id)
                    ->ignore($projectId),
            ],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
