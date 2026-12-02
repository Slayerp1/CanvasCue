<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\ExportThreadFilter;
use App\Models\Canvas;

class ExportCanvasToCsv
{
    /**
     * Generate a CSV string containing all threads and their latest comments.
     */
    public function execute(Canvas $canvas, ?ExportThreadFilter $filter = null): string
    {
        $threads = ($filter ?? new ExportThreadFilter)->apply($canvas->commentThreads())
            ->with(['creator', 'assignee', 'comments' => function ($query) {
                $query->orderBy('created_at', 'asc');
            }])
            ->orderBy('created_at', 'desc')
            ->get();

        // Use memory stream for generating the CSV string
        $handle = fopen('php://temp', 'r+');

        // Headers
        fputcsv($handle, [
            'Thread ID',
            'Status',
            'Priority',
            'Created By',
            'Assignee',
            'Target Path',
            'Latest Comment',
            'Deep Link',
            'Created At',
        ]);

        foreach ($threads as $thread) {
            $latestComment = $thread->comments->last();

            fputcsv($handle, array_map([self::class, 'cell'], [
                $thread->public_id,
                $thread->status,
                $thread->priority ?? 'normal',
                $thread->creator ? $thread->creator->name : 'Unknown',
                $thread->assignee ? $thread->assignee->name : 'Unassigned',
                $thread->route_context,
                $latestComment ? $latestComment->body : '',
                url("/canvases/{$canvas->public_id}/review?thread={$thread->public_id}"),
                $thread->created_at->toIso8601String(),
            ]));
        }

        rewind($handle);
        $csvContent = stream_get_contents($handle);
        fclose($handle);

        return $csvContent;
    }

    /**
     * Spreadsheet formula injection: a cell starting with = + - @ (or a tab or carriage return) runs as a
     * formula when the export is opened in Excel or Sheets. Comment text and names come from reviewers,
     * including guests, so such cells are prefixed with an apostrophe to make them plain text.
     */
    public static function cell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
