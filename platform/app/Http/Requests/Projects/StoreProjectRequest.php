<?php

namespace App\Http\Requests\Projects;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace
            && Gate::forUser($this->user())->allows('create', [Project::class, $workspace]);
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
            'visibility' => ['nullable', Rule::in([Project::VISIBILITY_WORKSPACE, Project::VISIBILITY_RESTRICTED])],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['string'],
        ];
    }
}
