<?php

namespace App\Http\Requests\Extension;

use App\Http\Requests\Comments\StoreCommentThreadRequest;

/**
 * Comment thread created from the browser extension. Same rules and authorization as the
 * review page; attachments are not sent by the extension.
 */
class StoreExtensionThreadRequest extends StoreCommentThreadRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_filter(
            parent::rules(),
            fn (string $key): bool => ! str_starts_with($key, 'attachments'),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
