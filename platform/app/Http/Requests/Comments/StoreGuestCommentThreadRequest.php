<?php

namespace App\Http\Requests\Comments;

class StoreGuestCommentThreadRequest extends StoreCommentThreadRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
