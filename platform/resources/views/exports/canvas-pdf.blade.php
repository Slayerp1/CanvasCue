<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Export: {{ $canvas->title }}</title>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #333;
            line-height: 1.4;
            font-size: 12px;
        }
        h1 {
            font-size: 20px;
            margin-bottom: 5px;
        }
        .meta {
            color: #666;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }
        .thread {
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-bottom: 15px;
            page-break-inside: avoid;
        }
        .thread-header {
            background-color: #f9fafb;
            padding: 10px;
            border-bottom: 1px solid #ddd;
        }
        .thread-status {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 10px;
            background-color: #e5e7eb;
            color: #374151;
        }
        .status-resolved { background-color: #d1fae5; color: #065f46; }
        .status-in_progress { background-color: #fef3c7; color: #92400e; }
        .thread-meta {
            margin-top: 5px;
            font-size: 11px;
            color: #6b7280;
        }
        .comment {
            padding: 10px;
            border-bottom: 1px dotted #eee;
        }
        .comment:last-child {
            border-bottom: none;
        }
        .comment-author {
            font-weight: bold;
            color: #111827;
        }
        .comment-time {
            color: #9ca3af;
            font-size: 10px;
            margin-left: 5px;
        }
        .comment-body {
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <h1>{{ $canvas->title }}</h1>
    <div class="meta">
        <strong>Source URL:</strong> {{ $canvas->source_url }}<br>
        <strong>Generated:</strong> {{ now()->toDateTimeString() }}<br>
        <strong>Total Threads:</strong> {{ $threads->count() }}
    </div>

    @foreach($threads as $thread)
        <div class="thread">
            <div class="thread-header">
                <div>
                    <span class="thread-status status-{{ $thread->status }}">{{ str_replace('_', ' ', $thread->status) }}</span>
                    <strong>Priority:</strong> {{ ucfirst($thread->priority ?? 'Normal') }}
                </div>
                <div class="thread-meta">
                    Reported by {{ $thread->creator ? $thread->creator->name : 'Unknown' }} 
                    | Assigned to: {{ $thread->assignee ? $thread->assignee->name : 'Unassigned' }}
                    | Route: {{ $thread->route_context ?: '/' }}
                </div>
            </div>
            
            @foreach($thread->comments as $comment)
                <div class="comment">
                    <span class="comment-author">{{ $comment->author ? $comment->author->name : 'Unknown' }}</span>
                    <span class="comment-time">{{ $comment->created_at->format('M d, Y H:i') }}</span>
                    <div class="comment-body">
                        {!! nl2br(e($comment->body)) !!}
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
