<?php

namespace App\Http\Requests\Canvases;

use App\Domain\Canvases\Actions\BulkUpdateCanvases;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateCanvasesRequest extends FormRequest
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
            'canvas_ids' => ['required', 'array', 'min:1', 'max:'.BulkUpdateCanvases::MAX_CANVASES],
            'canvas_ids.*' => ['required', 'string', 'max:26'],
            'action' => ['required', 'string', Rule::in(BulkUpdateCanvases::ACTIONS)],
            // Null moves the canvases out of their project.
            'project_id' => ['nullable', 'string', 'max:26'],
        ];
    }
}
