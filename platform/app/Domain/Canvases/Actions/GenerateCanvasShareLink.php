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

    /** Length of the short link code (/l/{code}): 10 base62 characters, about 59 bits. */
    public const SHORT_CODE_LENGTH = 10;

    /**
     * The short code of a share link (/l/{code}), derived the same way as the guest token and stored only
     * as a SHA-256 hash. Short enough to read out, long enough that guessing one is impractical with the
     * route's rate limit.
     */
    public static function shortCodeFor(CanvasShareLink|string $link): string
    {
        $publicId = $link instanceof CanvasShareLink ? $link->public_id : $link;
        $bytes = hash_hmac('sha256', 'canvas-short-link|'.$publicId, (string) config('app.key'), true);
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $code = '';
        for ($i = 0; $i < self::SHORT_CODE_LENGTH; $i++) {
            $code .= $alphabet[ord($bytes[$i]) % 62];
        }

        return $code;
    }

    /**
     * @return array{token: string, code: string, link: CanvasShareLink}
     */
    public function handle(Canvas $canvas, User $creator, ?\DateTimeInterface $expiresAt = null): array
    {
        $publicId = (string) Str::ulid();
        $token = self::tokenFor($publicId);

        $link = CanvasShareLink::create([
            'public_id' => $publicId,
            'canvas_id' => $canvas->id,
            'token_hash' => hash('sha256', $token),
            'short_code_hash' => hash('sha256', self::shortCodeFor($publicId)),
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
            'code' => self::shortCodeFor($publicId),
            'link' => $link,
        ];
    }

    /**
     * The canvas's current share link (guest token and short code), creating one when none can be reused.
     * Links made before tokens were derivable (random tokens) keep working but cannot be shown again,
     * so they are skipped here.
     *
     * @return array{token: string, code: string, link: CanvasShareLink}
     */
    public function current(Canvas $canvas, User $actor): array
    {
        $links = CanvasShareLink::query()
            ->where('canvas_id', $canvas->id)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()->addDay()))
            ->orderByDesc('id')
            ->get();

        foreach ($links as $link) {
            $token = self::tokenFor($link);
            if (! hash_equals($link->token_hash, hash('sha256', $token))) {
                continue;
            }
            $code = self::shortCodeFor($link);
            // Links created before short codes existed get theirs now.
            if ($link->short_code_hash === null) {
                $link->forceFill(['short_code_hash' => hash('sha256', $code)])->save();
            }

            return ['token' => $token, 'code' => $code, 'link' => $link];
        }

        return $this->handle($canvas, $actor);
    }
}
