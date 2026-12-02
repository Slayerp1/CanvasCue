<?php

namespace App\Domain\Canvases\Email;

use App\Models\Asset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Turns a stored .eml into the sanitized document an email canvas shows (ADR-010). Results are cached
 * per file checksum, so each version renders from its own file and nothing extra is stored.
 */
class EmailRenderer
{
    /** Bump when parsing or sanitizing changes, so cached renders refresh. */
    public const VERSION = 1;

    /** Layout width the message is rendered at; comment pins are relative to it. */
    public const WIDTH = 760;

    public function __construct(
        private readonly EmlParser $parser,
        private readonly EmailHtmlSanitizer $sanitizer,
    ) {}

    /**
     * @return array{document: string, subject: string, fromName: ?string, fromAddress: ?string, date: ?string, blockedImages: int, plainText: bool}
     */
    public function render(Asset $asset): array
    {
        $key = 'email-render:v'.self::VERSION.':'.($asset->checksum ?: $asset->id.'-'.$asset->updated_at?->timestamp);

        return Cache::remember($key, now()->addDay(), function () use ($asset): array {
            $raw = (string) Storage::disk($asset->disk)->get($asset->path);

            return $this->renderRaw($raw);
        });
    }

    /** @return array{document: string, subject: string, fromName: ?string, fromAddress: ?string, date: ?string, blockedImages: int, plainText: bool} */
    public function renderRaw(string $raw): array
    {
        $email = $this->parser->parse($raw);
        $plainText = $email->html === null;
        $clean = $plainText
            ? ['body' => '<pre class="cc-plain">'.htmlspecialchars((string) $email->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</pre>', 'styles' => '', 'blockedImages' => 0]
            : $this->sanitizer->sanitize((string) $email->html, $email->inlineImages);

        $document = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'html,body{margin:0;background:#fff;}body{width:'.self::WIDTH.'px;overflow:hidden;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#222;}'
            .'.cc-plain{white-space:pre-wrap;word-wrap:break-word;font:13px/1.55 ui-monospace,SFMono-Regular,Menlo,monospace;padding:20px;margin:0;}'
            .'img[data-blocked]{background:#f1f0ee;outline:1px dashed #c9c5c0;min-width:24px;min-height:24px;}'
            .'</style><style>'.$clean['styles'].'</style></head><body>'.$clean['body'].'</body></html>';

        return [
            'document' => $document,
            'subject' => $email->subject,
            'fromName' => $email->fromName,
            'fromAddress' => $email->fromAddress,
            'date' => $email->date?->toISOString(),
            'blockedImages' => $clean['blockedImages'],
            'plainText' => $plainText,
        ];
    }
}
