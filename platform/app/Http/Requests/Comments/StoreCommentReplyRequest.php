<?php

namespace App\Http\Requests\Comments;

use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
            'attachments' => ['nullable', 'array', 'max:'.CommentAttachment::MAX_FILES],
            'attachments.*' => ['file', 'max:'.CommentAttachment::MAX_KILOBYTES, 'mimetypes:'.implode(',', CommentAttachment::ALLOWED_MIME_TYPES)],
            'visibility' => ['nullable', Rule::in([Comment::VISIBILITY_PUBLIC, Comment::VISIBILITY_TEAM])],
        ];
    }
}
