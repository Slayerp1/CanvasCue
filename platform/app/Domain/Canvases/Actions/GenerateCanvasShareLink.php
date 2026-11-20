<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\User;
use Illuminate\Support\Str;

class GenerateCanvasShareLink
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    /**
     * The guest token of a share link, derived from the link's public id and the application key.
     * Only its SHA-256 hash is stored; deriving it again lets the owner copy the same link later
     * without CanvasCue ever keeping the raw token. Rotating APP_KEY invalidates these links.
     */
    public static function tokenFor(CanvasShareLink|string $link): string
    {
        $publicId = $link instanceof CanvasShareLink ? $link->public_id : $link;
        $key = (string) config('app.key');

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'canvas-share-link|'.$publicId, $key, true)), '+/', '-_'), '=');
    }

    /**
     * @return array{token: string, link: CanvasShareLink}
     */
    public function handle(Canvas $canvas, User $creator, ?\DateTimeInterface $expiresAt = null): array
    {
        $publicId = (string) Str::ulid();
        $token = self::tokenFor($publicId);

        $link = CanvasShareLink::create([
            'public_id' => $publicId,
            'canvas_id' => $canvas->id,
            'token_hash' => hash('sha256', $token),
            'created_by_user_id' => $creator->id,
            'expires_at' => $expiresAt,
        ]);

        $this->recordActivity->handle(
            $canvas->workspace_id,
            $creator,
            $canvas,
            'canvas.share_link_created',
            ['canvas_public_id' => $canvas->public_id]
        );

        return [
            'token' => $token,
            'link' => $link,
        ];
    }

    /**
     * The guest token of the canvas's current share link, creating one when none can be reused.
     * Links made before tokens were derivable (random tokens) keep working but cannot be shown again,
     * so they are skipped here.
     */
    public function current(Canvas $canvas, User $actor): string
    {
        $links = CanvasShareLink::query()
            ->where('canvas_id', $canvas->id)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()->addDay()))
            ->orderByDesc('id')
            ->get();

        foreach ($links as $link) {
            $token = self::tokenFor($link);
            if (hash_equals($link->token_hash, hash('sha256', $token))) {
                return $token;
            }
        }

        return $this->handle($canvas, $actor)['token'];
    }
}
