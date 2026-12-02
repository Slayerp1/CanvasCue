<?php

namespace App\Support;

/**
 * Text for MailMessage lines and greetings, which Laravel renders as Markdown. User-chosen values (names,
 * guest display names) are escaped so a name like "[Reset password](https://evil.example)" shows as text
 * instead of becoming a link in a real CanvasCue email (security review 2026-12-02).
 */
class MailText
{
    public static function plain(?string $text): string
    {
        $text = preg_replace('/\s+/', ' ', (string) $text) ?? '';

        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text) ?? '';
    }
}
