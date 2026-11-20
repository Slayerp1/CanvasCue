<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The unsubscribe link in emails to people outside the workspace. The signed URL is the proof; GET only
 * shows a confirmation (mail scanners follow links), POST records the opt-out. POST also serves RFC 8058
 * one-click unsubscribe from mail clients, so this route is exempt from CSRF.
 */
class CanvasUnsubscribeController extends Controller
{
    public function show(Request $request, Canvas $canvas, string $recipient): Response
    {
        $this->ensureHash($recipient);

        return response()->view('unsubscribe', [
            'canvasTitle' => $canvas->title,
            'action' => $request->fullUrl(),
            'done' => false,
        ]);
    }

    public function store(Request $request, Canvas $canvas, string $recipient, ClientEmailPreferences $preferences): Response
    {
        $this->ensureHash($recipient);
        $preferences->optOut($canvas, $recipient);

        return response()->view('unsubscribe', [
            'canvasTitle' => $canvas->title,
            'action' => null,
            'done' => true,
        ]);
    }

    private function ensureHash(string $recipient): void
    {
        abort_unless(preg_match('/^[0-9a-f]{64}$/', $recipient) === 1, 404);
    }
}
