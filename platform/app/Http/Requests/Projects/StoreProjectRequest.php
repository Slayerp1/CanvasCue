<?php

namespace App\Http\Requests\Projects;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            // Sub-project: public id of a project in the same workspace that this user can edit.
            'parent_project_id' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $parentId = $this->input('parent_project_id');
            if ($parentId === null || $parentId === '') {
                return;
            }

            $parent = $this->parentProject();
            if ($parent === null || $parent->archived_at !== null || ! Gate::forUser($this->user())->allows('update', $parent)) {
                $validator->errors()->add('parent_project_id', 'You can only add sub-projects to active projects you can edit.');

                return;
            }

            if ($parent->depth() >= Project::MAX_DEPTH) {
                $validator->errors()->add('parent_project_id', 'Projects can be nested at most '.Project::MAX_DEPTH.' levels deep.');
            }
        });
    }

    /** The parent project, only if it belongs to the workspace in the URL. */
    public function parentProject(): ?Project
    {
        $workspace = $this->route('workspace');
        $parentId = $this->input('parent_project_id');

        return $workspace instanceof Workspace && is_string($parentId) && $parentId !== ''
            ? Project::query()->where('workspace_id', $workspace->id)->where('public_id', $parentId)->first()
            : null;
    }
}
