<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ExportCanvasToCsv;
use App\Domain\Canvases\Actions\ExportCanvasToPdf;
use App\Domain\Canvases\Services\ExportThreadFilter;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    use AuthorizesRequests;

    public function csv(Request $request, Canvas $canvas, ExportCanvasToCsv $exportCanvasToCsv)
    {
        Gate::authorize('view', $canvas);

        $filter = ExportThreadFilter::fromRequest($request);
        $csvContent = $exportCanvasToCsv->execute($canvas, $filter);

        $filename = Str::slug($canvas->title).'-'.$filter->suffix().'.csv';

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function pdf(Request $request, Canvas $canvas, ExportCanvasToPdf $exportCanvasToPdf)
    {
        Gate::authorize('view', $canvas);

        $filter = ExportThreadFilter::fromRequest($request);
        $pdf = $exportCanvasToPdf->execute($canvas, $filter);

        $filename = Str::slug($canvas->title).'-'.$filter->suffix().'.pdf';

        return $pdf->download($filename);
    }
}
