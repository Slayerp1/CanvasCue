<?php

namespace App\Http\Requests\Comments;

use App\Models\CommentThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCommentReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $commentThread = $this->route('commentThread');

        return $commentThread instanceof CommentThread
            && Gate::forUser($this->user())->allows('reply', $commentThread);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }
}
