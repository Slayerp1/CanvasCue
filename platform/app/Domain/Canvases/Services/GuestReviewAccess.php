<?php

namespace App\Domain\Canvases\Services;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use Illuminate\Cookie\CookieJar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestReviewAccess
{
    /** Display name of an invited guest who has not told us their name yet. */
    public const PLACEHOLDER_NAME = 'Guest reviewer';

    public function __construct(
        private readonly CookieJar $cookies,
        private readonly RecordActivity $recordActivity,
    ) {}

    public function resolveCanvasOrFail(string $token): Canvas
    {
        $hash = hash('sha256', $token);

        // A share link opens with its long guest token or its short code (/l/{code}).
        $link = CanvasShareLink::query()
            ->where(fn ($query) => $query->where('token_hash', $hash)->orWhere('short_code_hash', $hash))
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if ($link) {
            $canvas = Canvas::query()->find($link->canvas_id);
            // A private ("Only me") canvas is never open to guests, whatever its stored guest mode.
            if ($canvas !== null && ! $canvas->is_private && $canvas->guest_access_mode === Canvas::GUEST_ACCESS_LINK) {
                return $canvas;
            }
        }

        // The original invitation link or its latest reminder link. Invitations also open link-shared
        // canvases (that mode is already open to anyone with the link), never disabled ones.
        $invitation = CanvasInvitation::query()
            ->where(fn ($query) => $query->where('token_hash', $hash)->orWhere('reminder_token_hash', $hash))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($invitation) {
            $canvas = Canvas::query()->find($invitation->canvas_id);
            if ($canvas !== null && ! $canvas->is_private && in_array($canvas->guest_access_mode, [Canvas::GUEST_ACCESS_INVITED, Canvas::GUEST_ACCESS_LINK], true)) {
                return $canvas;
            }
        }

        abort(404, 'Invalid or expired share link.');
    }

    public function assertUnlocked(Request $request, Canvas $canvas): void
    {
        abort_if(
            $canvas->password_hash && ! $request->session()->has('unlocked_canvas_'.$canvas->id),
            403,
            'Canvas password required.',
        );
    }

    public function assertCanComment(Request $request, Canvas $canvas): GuestIdentity
    {
        $this->assertUnlocked($request, $canvas);

        abort_unless($canvas->guest_commenting_enabled, 403, 'Guest commenting is paused.');
        abort_if($canvas->feedback_deadline_at?->isPast(), 403, 'The feedback deadline has passed.');
        abort_unless($canvas->status === Canvas::STATUS_ACTIVE && $canvas->archived_at === null, 403, 'This review is not accepting comments.');

        $identity = $this->identity($request, $canvas);
        abort_if($identity === null || $this->needsName($identity), 403, 'Guest identification is required.');

        $identity->forceFill(['last_seen_at' => now()])->save();

        return $identity;
    }

    /**
     * Non-throwing mirror of assertCanComment's canvas rules, used to decide
     * whether a guest's own comments are still editable in the review payload.
     */
    public function acceptsGuestComments(Canvas $canvas): bool
    {
        return $this->guestCommentBlockReason($canvas) === null;
    }

    /**
     * Why guests cannot comment on this canvas right now (null when they can): "paused" (commenting
     * turned off), "deadline" (the feedback deadline has passed) or "closed" (finished or archived).
     */
    public function guestCommentBlockReason(Canvas $canvas): ?string
    {
        return match (true) {
            ! $canvas->guest_commenting_enabled => 'paused',
            (bool) $canvas->feedback_deadline_at?->isPast() => 'deadline',
            $canvas->status !== Canvas::STATUS_ACTIVE || $canvas->archived_at !== null => 'closed',
            default => null,
        };
    }

    /**
     * Resolve a comment the current guest authored on this canvas, or fail with 404/403.
     */
    public function ownedComment(Canvas $canvas, GuestIdentity $identity, string $commentPublicId): Comment
    {
        $comment = Comment::query()
            ->where('public_id', $commentPublicId)
            ->whereNull('deleted_at')
            ->where('visibility', Comment::VISIBILITY_PUBLIC)
            ->whereHas('thread', fn ($query) => $query
                ->where('canvas_id', $canvas->id)
                ->where('visibility', CommentThread::VISIBILITY_PUBLIC))
            ->firstOrFail();

        abort_unless($comment->guest_identity_id !== null && $comment->guest_identity_id === $identity->id, 403, 'You can only change your own comments.');

        return $comment;
    }

    public function assertCanFinish(Request $request, Canvas $canvas): GuestIdentity
    {
        $this->assertUnlocked($request, $canvas);
        abort_unless($canvas->status === Canvas::STATUS_ACTIVE && $canvas->archived_at === null, 403, 'This review cannot be finished.');

        $identity = $this->identity($request, $canvas);
        abort_if($identity === null || $this->needsName($identity), 403, 'Guest identification is required.');

        return $identity;
    }

    public function acceptInvitation(string $token): ?CanvasInvitation
    {
        return DB::transaction(function () use ($token): ?CanvasInvitation {
            $invitation = CanvasInvitation::query()
                ->with('canvas')
                ->where(fn ($query) => $query->where('token_hash', hash('sha256', $token))->orWhere('reminder_token_hash', hash('sha256', $token)))
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation && $invitation->accepted_at === null) {
                $invitation->forceFill(['accepted_at' => now()])->save();
                $this->recordActivity->handle(
                    $invitation->canvas->workspace_id,
                    null,
                    $invitation,
                    'canvas.invitation_accepted',
                    [
                        'canvas_public_id' => $invitation->canvas->public_id,
                        'invitation_public_id' => $invitation->public_id,
                    ],
                );
            }

            return $invitation;
        });
    }

    public function identify(Request $request, Canvas $canvas, string $name, ?string $email): GuestIdentity
    {
        $this->assertUnlocked($request, $canvas);
        $cookieName = $this->cookieName($canvas);
        $rawToken = $request->cookie($cookieName);

        if (! is_string($rawToken) || strlen($rawToken) < 32) {
            $rawToken = Str::random(64);
        }

        $this->cookies->queue(
            $cookieName,
            $rawToken,
            60 * 24 * 365,
            // Sent on both /guest/c/{token} and short /l/{code} pages; the name is canvas-specific.
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'strict',
        );

        return GuestIdentity::query()->updateOrCreate(
            [
                'canvas_id' => $canvas->id,
                'browser_token_hash' => hash('sha256', $rawToken),
            ],
            [
                'display_name' => trim($name),
                'email' => $email !== null ? strtolower(trim($email)) : null,
                'last_seen_at' => now(),
            ],
        );
    }

    public function identity(Request $request, Canvas $canvas): ?GuestIdentity
    {
        $rawToken = $request->cookie($this->cookieName($canvas));
        if (! is_string($rawToken) || strlen($rawToken) < 32) {
            return null;
        }

        return GuestIdentity::query()
            ->where('canvas_id', $canvas->id)
            ->where('browser_token_hash', hash('sha256', $rawToken))
            ->first();
    }

    public function needsName(GuestIdentity $identity): bool
    {
        $name = trim((string) $identity->display_name);

        return $name === '' || $name === self::PLACEHOLDER_NAME;
    }

    public function cookieName(Canvas $canvas): string
    {
        return 'canvascue_guest_'.$canvas->public_id;
    }
}
