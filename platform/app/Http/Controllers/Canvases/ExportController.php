<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ExportCanvasToCsv;
use App\Domain\Canvases\Actions\ExportCanvasToPdf;
use App\Models\Canvas;
use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    use AuthorizesRequests;

    public function csv(Canvas $canvas, ExportCanvasToCsv $exportCanvasToCsv)
    {
        $this->authorize('view', $canvas);

        $csvContent = $exportCanvasToCsv->execute($canvas);

        $filename = Str::slug($canvas->title) . '-export.csv';

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function pdf(Canvas $canvas, ExportCanvasToPdf $exportCanvasToPdf)
    {
        $this->authorize('view', $canvas);

        $pdf = $exportCanvasToPdf->execute($canvas);

        $filename = Str::slug($canvas->title) . '-export.pdf';

        return $pdf->download($filename);
    }
}
