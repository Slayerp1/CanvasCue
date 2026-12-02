<?php

namespace App\Http\Requests\Comments;

use App\Domain\Comments\Actions\UpdateCommentThreadTriage;
use App\Models\CommentThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCommentThreadTriageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $commentThread = $this->route('commentThread');

        return $commentThread instanceof CommentThread
            && Gate::forUser($this->user())->allows('update', $commentThread);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'assigned_to_user_id' => ['nullable', 'string', Rule::exists('users', 'public_id')],
            'priority' => ['required', 'string', Rule::in(UpdateCommentThreadTriage::PRIORITIES)],
            'labels' => ['nullable', 'array', 'max:10'],
            'labels.*' => ['string', 'max:40'],
            'label_colors' => ['nullable', 'array', 'max:10'],
            'label_colors.*' => ['string', Rule::in(UpdateCommentThreadTriage::LABEL_COLORS)],
        ];
    }
}
