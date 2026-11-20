<?php

namespace App\Http\Requests\Comments;

use App\Models\Canvas;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCommentThreadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $canvas = $this->route('canvas');

        return $canvas instanceof Canvas
            && Gate::forUser($this->user())->allows('create', [CommentThread::class, $canvas]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A text suggestion may stand on its own; otherwise a comment needs a body.
            'body' => ['required_without:suggestion', 'nullable', 'string', 'max:5000'],
            'suggestion' => ['nullable', 'array'],
            'suggestion.original' => ['required_with:suggestion', 'string', 'max:2000'],
            'suggestion.suggested' => ['required_with:suggestion', 'string', 'max:2000', 'different:suggestion.original'],
            'title' => ['nullable', 'string', 'max:160'],
            'attachments' => ['nullable', 'array', 'max:'.CommentAttachment::MAX_FILES],
            'attachments.*' => ['file', 'max:'.CommentAttachment::MAX_KILOBYTES, 'mimetypes:'.implode(',', CommentAttachment::ALLOWED_MIME_TYPES)],
            'visibility' => ['nullable', Rule::in([CommentThread::VISIBILITY_PUBLIC, CommentThread::VISIBILITY_TEAM])],
            'labels' => ['nullable', 'array', 'max:10'],
            'labels.*' => ['string', 'max:50'],
            'canvas_version_id' => ['nullable', 'string'],
            'anchor' => ['required', 'array'],
            'anchor.normalized' => ['required', 'array'],
            'anchor.normalized.x' => ['required', 'numeric', 'between:0,1'],
            'anchor.normalized.y' => ['required', 'numeric', 'between:0,1'],
            'anchor.viewport' => ['required', 'array'],
            'anchor.viewport.width' => ['required', 'integer', 'min:1', 'max:10000'],
            'anchor.viewport.height' => ['required', 'integer', 'min:1', 'max:10000'],
            // Preview mode the comment was left in, so selecting it can restore that layout.
            'anchor.viewport.mode' => ['nullable', 'string', 'in:desktop,tablet,mobile'],
            'anchor.route' => ['nullable', 'array'],
            'anchor.route.path' => ['nullable', 'string', 'max:2048'],
            'anchor.route.title' => ['nullable', 'string', 'max:255'],
            'anchor.scroll' => ['nullable', 'array'],
            'anchor.scroll.x' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'anchor.scroll.y' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            // Element anchor reported by the target bridge: the clicked element and the click's offset within it.
            // Reviewer's browser context ("Comment left on"), derived client-side from the user agent.
            'anchor.client' => ['nullable', 'array'],
            'anchor.client.browser' => ['nullable', 'string', 'max:60'],
            'anchor.client.os' => ['nullable', 'string', 'max:60'],
            'anchor.client.device' => ['nullable', 'string', 'in:desktop,tablet,mobile'],
            'anchor.selection' => ['nullable', 'array'],
            'anchor.selection.selector' => ['nullable', 'string', 'max:1024'],
            'anchor.selection.text' => ['nullable', 'string', 'max:300'],
            'anchor.selection.offset' => ['nullable', 'array'],
            'anchor.selection.offset.x' => ['nullable', 'numeric', 'between:0,1'],
            'anchor.selection.offset.y' => ['nullable', 'numeric', 'between:0,1'],
            'anchor.selection.document' => ['nullable', 'array'],
            'anchor.selection.document.x' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'anchor.selection.document.y' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }
}
