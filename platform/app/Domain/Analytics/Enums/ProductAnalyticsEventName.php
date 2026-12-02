<?php

namespace App\Domain\Analytics\Enums;

enum ProductAnalyticsEventName: string
{
    case WorkspaceSearchPerformed = 'workspace_search_performed';
    case CanvasCreated = 'canvas_created';
    case CommentThreadCreated = 'comment_thread_created';
    case CommentReplyCreated = 'comment_reply_created';
    case ReviewFinished = 'review_finished';
    // Which websites can be framed directly (compatibility telemetry). Only the outcome and a fixed reason
    // code are kept: never the URL, host or any page content.
    case ReviewCompatibilityChecked = 'review_compatibility_checked';

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return match ($this) {
            self::WorkspaceSearchPerformed => [
                'result_count' => ['required', 'integer', 'min:0', 'max:80'],
                'page' => ['required', 'integer', 'min:1', 'max:100'],
                'per_page' => ['required', 'integer', 'min:1', 'max:20'],
                'has_more' => ['required', 'boolean'],
            ],
            self::CanvasCreated => [
                'canvas_type' => ['required', 'string', 'in:website,image,pdf'],
            ],
            self::CommentThreadCreated, self::CommentReplyCreated => [
                'actor_type' => ['required', 'string', 'in:member,guest'],
            ],
            self::ReviewFinished => [
                'actor_type' => ['required', 'string', 'in:member,guest'],
                'outcome' => ['required', 'string', 'in:approved,changes_requested'],
            ],
            self::ReviewCompatibilityChecked => [
                'state' => ['required', 'string', 'in:candidate,blocked,unreachable'],
                'reason' => ['required', 'string', 'in:headers_allow_direct_iframe_candidate,x_frame_options_deny,x_frame_options_sameorigin,csp_frame_ancestors,target_http_status,unsafe_url,probe_failed'],
                'scope' => ['required', 'string', 'in:public_url,local_fixture'],
            ],
        };
    }
}
