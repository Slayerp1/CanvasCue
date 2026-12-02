<?php

namespace App\Http\Requests\Canvases;

use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Models\Canvas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReviewDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $canvas = $this->route('canvas');

        return ! $canvas instanceof Canvas
            || ($this->user() !== null && $this->user()->can('update', $canvas));
    }

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        $this->merge([
            'decision' => $this->input('decision', ReviewDecisionOutcome::Approved->value),
            'note' => is_string($note) && trim($note) !== '' ? trim($note) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(ReviewDecisionOutcome::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'canvas_version_id' => ['nullable', 'ulid'],
        ];
    }
}
