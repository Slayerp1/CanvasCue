<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\CreateCanvasVersion;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CanvasVersionController extends Controller
{
    public function store(
        Request $request,
        Canvas $canvas,
        CreateCanvasVersion $createCanvasVersion,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $createCanvasVersion->execute($canvas, $request->user());

        return back()->with('status', 'canvas-version-created');
    }
}
