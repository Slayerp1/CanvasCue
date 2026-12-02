<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\GenerateCanvasShareLink;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * One short link for everyone (/l/{code}#/page/path, or /l/{code}/comment/{thread} for one comment). Signed-in people who may open the canvas get the
 * team review screen; anyone else gets the guest view when the canvas is shared with "Anyone with the
 * link", or is asked to sign in. The page path after "#" never reaches the server: browsers keep it
 * across these redirects and the review page opens the site on that page.
 */
class CanvasShortLinkController extends Controller
{
    public function __invoke(Request $request, string $code): InertiaResponse|RedirectResponse
    {
        abort_unless(preg_match('/^[0-9A-Za-z]{'.GenerateCanvasShareLink::SHORT_CODE_LENGTH.'}$/', $code) === 1, 404);

        $link = CanvasShareLink::query()
            ->where('short_code_hash', hash('sha256', $code))
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
        $canvas = $link ? Canvas::query()->find($link->canvas_id) : null;
        abort_if($canvas === null, 404, 'This link is invalid or has been turned off.');

        $user = $request->user();
        if ($user !== null && $user->can('view', $canvas)) {
            // Keep "?thread=" so a comment link opens that comment; the review page checks it.
            $thread = $request->query('thread');

            return redirect()->route('canvases.review', array_filter([
                'canvas' => $canvas->public_id,
                'thread' => is_string($thread) && self::isThreadId($thread) ? $thread : null,
            ]));
        }

        if ($canvas->guest_access_mode === Canvas::GUEST_ACCESS_LINK && ! $canvas->is_private) {
            return app()->call([app(GuestAccessController::class), 'show'], ['request' => $request, 'token' => $code]);
        }

        // Team-only canvas: sign in first, then come back to this link.
        abort_if($user !== null, 403, 'You do not have access to this canvas.');

        return redirect()->guest(route('login'));
    }

    /**
     * /l/{code}/comment/{thread}: the short link opened on one comment. The thread is only a hint;
     * the review page shows it only when this viewer may see it, so nothing leaks here.
     */
    public function comment(string $code, string $thread): RedirectResponse
    {
        abort_unless(self::isThreadId($thread), 404);

        return redirect()->route('canvases.short-link', ['code' => $code, 'thread' => $thread]);
    }

    private static function isThreadId(string $value): bool
    {
        return preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value) === 1;
    }
}
