<?php

namespace App\Http\Requests\Comments;

class StoreGuestCommentReplyRequest extends StoreCommentReplyRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
