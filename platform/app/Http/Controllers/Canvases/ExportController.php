<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ExportCanvasToCsv;
use App\Domain\Canvases\Actions\ExportCanvasToPdf;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    use AuthorizesRequests;

    public function csv(Canvas $canvas, ExportCanvasToCsv $exportCanvasToCsv)
    {
        Gate::authorize('view', $canvas);

        $csvContent = $exportCanvasToCsv->execute($canvas);

        $filename = Str::slug($canvas->title).'-export.csv';

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function pdf(Canvas $canvas, ExportCanvasToPdf $exportCanvasToPdf)
    {
        Gate::authorize('view', $canvas);

        $pdf = $exportCanvasToPdf->execute($canvas);

        $filename = Str::slug($canvas->title).'-export.pdf';

        return $pdf->download($filename);
    }
}
