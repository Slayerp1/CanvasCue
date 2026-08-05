<?php

namespace App\Http\Requests\Canvases;

use App\Models\Canvas;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCanvasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        if ($project instanceof Project) {
            return Gate::forUser($this->user())->allows('create', [Canvas::class, $project]);
        }

        $workspace = $this->route('workspace');
        if ($workspace instanceof Workspace) {
            return Gate::forUser($this->user())->allows('createGlobal', [Canvas::class, $workspace]);
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:160'],
            'source_url' => ['required', 'string', 'max:2048'],
        ];
    }
}
