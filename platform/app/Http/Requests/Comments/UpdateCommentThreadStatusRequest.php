<?php

namespace App\Http\Requests\Comments;

use App\Models\CommentThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCommentThreadStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $commentThread = $this->route('commentThread');

        return $commentThread instanceof CommentThread
            && Gate::forUser($this->user())->allows('changeStatus', $commentThread);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(CommentThread::STATUSES)],
        ];
    }
}
