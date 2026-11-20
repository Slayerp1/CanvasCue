<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use App\Models\CanvasEmailOptOut;
use Illuminate\Support\Facades\URL;

/**
 * Whether CanvasCue may email someone outside the workspace about a canvas: the canvas owner can switch
 * client emails off, and each recipient can unsubscribe with the signed link in the email.
 */
class ClientEmailPreferences
{
    public const SETTING = 'client_emails_enabled';

    public static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public function enabledFor(Canvas $canvas): bool
    {
        return data_get($canvas->settings, self::SETTING, true) !== false;
    }

    public function hasOptedOut(Canvas $canvas, string $email): bool
    {
        return CanvasEmailOptOut::query()
            ->where('canvas_id', $canvas->id)
            ->where('email_hash', self::hash($email))
            ->exists();
    }

    /** Null when the email may go out, otherwise the reason it must not. */
    public function blockReason(Canvas $canvas, string $email): ?string
    {
        if (! $this->enabledFor($canvas)) {
            return 'client_emails_disabled';
        }

        return $this->hasOptedOut($canvas, $email) ? 'recipient_unsubscribed' : null;
    }

    /** Signed, non-expiring link; it carries a hash of the address, never the address itself. */
    public function unsubscribeUrl(Canvas $canvas, string $email): string
    {
        return URL::signedRoute('canvases.unsubscribe', [
            'canvas' => $canvas->public_id,
            'recipient' => self::hash($email),
        ]);
    }

    public function optOut(Canvas $canvas, string $emailHash): void
    {
        CanvasEmailOptOut::query()->firstOrCreate(['canvas_id' => $canvas->id, 'email_hash' => $emailHash]);
    }
}
