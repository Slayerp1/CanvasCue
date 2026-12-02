<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\ExportThreadFilter;
use App\Models\Canvas;
use Barryvdh\DomPDF\Facade\Pdf;

class ExportCanvasToPdf
{
    /**
     * Generate a PDF report containing all threads and comments.
     */
    public function execute(Canvas $canvas, ?ExportThreadFilter $filter = null)
    {
        $threads = ($filter ?? new ExportThreadFilter)->apply($canvas->commentThreads())
            ->with(['creator', 'assignee', 'comments' => function ($query) {
                $query->orderBy('created_at', 'asc');
            }, 'comments.author'])
            ->orderBy('created_at', 'desc')
            ->get();

        return Pdf::loadView('exports.canvas-pdf', [
            'canvas' => $canvas,
            'threads' => $threads,
        ]);
    }
}
