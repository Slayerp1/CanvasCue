<?php

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && Gate::forUser($this->user())->allows('update', $project);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'string', 'max:32'],
            'visibility' => ['nullable', Rule::in([Project::VISIBILITY_WORKSPACE, Project::VISIBILITY_RESTRICTED, Project::VISIBILITY_PUBLIC])],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['string'],
        ];
    }
}
