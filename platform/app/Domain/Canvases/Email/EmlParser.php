<?php

namespace App\Domain\Canvases\Email;

use Carbon\CarbonImmutable;

/**
 * Reads a saved email (.eml, RFC 822 / MIME) with PHP's own extensions (ADR-010). It keeps only what an
 * email canvas shows: subject, sender, date, the HTML (or plain-text) body and inline images. Recipients
 * (To/Cc/Bcc) are never returned.
 */
class EmlParser
{
    private const MAX_DEPTH = 10;

    private const MAX_PARTS = 200;

    public const MAX_INLINE_IMAGE_BYTES = 5 * 1024 * 1024;

    public const MAX_INLINE_TOTAL_BYTES = 15 * 1024 * 1024;

    private const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private int $parts = 0;

    /** Cheap check used when sniffing uploads: header block with typical email headers, then a body. */
    public function looksLikeEmail(string $raw): bool
    {
        $raw = $this->normalizeNewlines(substr($raw, 0, 65536));
        $split = strpos($raw, "\n\n");
        if ($split === false || $split === 0) {
            return false;
        }
        $headerBlock = substr($raw, 0, $split);
        if (! preg_match('/^[A-Za-z0-9-]+:/', $headerBlock)) {
            return false;
        }
        $headers = $this->parseHeaders($headerBlock);

        return array_intersect(array_keys($headers), ['from', 'subject', 'date', 'mime-version']) !== [];
    }

    public function parse(string $raw): ParsedEmail
    {
        $this->parts = 0;
        [$headers, $body] = $this->split($this->normalizeNewlines($raw));

        $collected = ['html' => null, 'text' => null, 'inline' => []];
        $this->walk($headers, $body, 0, $collected);

        [$fromName, $fromAddress] = $this->sender($headers['from'] ?? '');

        return new ParsedEmail(
            subject: $this->cleanLine($this->decodeHeader($headers['subject'] ?? '')),
            fromName: $fromName,
            fromAddress: $fromAddress,
            date: $this->date($headers['date'] ?? null),
            html: $collected['html'],
            text: $collected['text'],
            inlineImages: $collected['inline'],
        );
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array{html: ?string, text: ?string, inline: array<string, array{mime: string, data: string}>}  $collected
     */
    private function walk(array $headers, string $body, int $depth, array &$collected): void
    {
        if ($depth > self::MAX_DEPTH || ++$this->parts > self::MAX_PARTS) {
            return;
        }

        [$type, $params] = $this->contentType($headers['content-type'] ?? 'text/plain');
        $disposition = strtolower(trim(explode(';', $headers['content-disposition'] ?? '')[0]));

        if (str_starts_with($type, 'multipart/')) {
            $boundary = $params['boundary'] ?? null;
            if ($boundary === null || $boundary === '') {
                return;
            }
            foreach ($this->multipartBodies($body, $boundary) as $partRaw) {
                [$partHeaders, $partBody] = $this->split($partRaw);
                $this->walk($partHeaders, $partBody, $depth + 1, $collected);
            }

            return;
        }

        if ($type === 'message/rfc822') {
            return; // Attached emails are not rendered.
        }

        $decoded = $this->decodeTransfer($body, strtolower(trim($headers['content-transfer-encoding'] ?? '')));

        if (in_array($type, self::IMAGE_TYPES, true) && isset($headers['content-id'])) {
            $cid = trim($headers['content-id'], " \t<>");
            $used = array_sum(array_map(fn (array $image) => strlen($image['data']), $collected['inline']));
            if ($cid !== '' && strlen($decoded) <= self::MAX_INLINE_IMAGE_BYTES && $used + strlen($decoded) <= self::MAX_INLINE_TOTAL_BYTES) {
                $collected['inline'][$cid] = ['mime' => $type, 'data' => $decoded];
            }

            return;
        }

        if ($disposition === 'attachment') {
            return;
        }

        if ($type === 'text/html' && $collected['html'] === null) {
            $collected['html'] = $this->toUtf8($decoded, $params['charset'] ?? null);
        } elseif ($type === 'text/plain' && $collected['text'] === null) {
            $collected['text'] = $this->toUtf8($decoded, $params['charset'] ?? null);
        }
    }

    /** @return list<string> */
    private function multipartBodies(string $body, string $boundary): array
    {
        $delimiter = '--'.$boundary;
        $parts = [];
        $current = null;

        foreach (explode("\n", $body) as $line) {
            $trimmed = rtrim($line, " \t");
            if ($trimmed === $delimiter.'--') {
                if ($current !== null) {
                    $parts[] = implode("\n", $current);
                }
                $current = null;
                break;
            }
            if ($trimmed === $delimiter) {
                if ($current !== null) {
                    $parts[] = implode("\n", $current);
                }
                $current = [];

                continue;
            }
            if ($current !== null) {
                $current[] = $line;
            }
        }
        if ($current !== null && $current !== []) {
            $parts[] = implode("\n", $current);
        }

        return $parts;
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function split(string $raw): array
    {
        $position = strpos($raw, "\n\n");
        if ($position === false) {
            return [$this->parseHeaders($raw), ''];
        }

        return [$this->parseHeaders(substr($raw, 0, $position)), substr($raw, $position + 2)];
    }

    /** @return array<string, string> lower-cased names; the first occurrence wins */
    private function parseHeaders(string $block): array
    {
        $unfolded = preg_replace("/\n[ \t]+/", ' ', $block) ?? $block;
        $headers = [];
        foreach (explode("\n", $unfolded) as $line) {
            $colon = strpos($line, ':');
            if ($colon === false || $colon === 0) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colon)));
            if (! preg_match('/^[a-z0-9-]+$/', $name) || isset($headers[$name])) {
                continue;
            }
            $headers[$name] = trim(substr($line, $colon + 1));
        }

        return $headers;
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function contentType(string $value): array
    {
        $segments = $this->splitParameters($value);
        $type = strtolower(trim(array_shift($segments) ?? 'text/plain')) ?: 'text/plain';
        $params = [];
        foreach ($segments as $segment) {
            $equals = strpos($segment, '=');
            if ($equals === false) {
                continue;
            }
            $key = strtolower(trim(substr($segment, 0, $equals)));
            $params[$key] = trim(trim(substr($segment, $equals + 1)), '"');
        }

        return [$type, $params];
    }

    /** Splits "a; b=1; c=\"x;y\"" on semicolons outside quotes. @return list<string> */
    private function splitParameters(string $value): array
    {
        $segments = [];
        $current = '';
        $quoted = false;
        foreach (str_split($value) as $char) {
            if ($char === '"') {
                $quoted = ! $quoted;
            }
            if ($char === ';' && ! $quoted) {
                $segments[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $segments[] = $current;

        return $segments;
    }

    private function decodeTransfer(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    private function toUtf8(string $value, ?string $charset): string
    {
        $charset = strtoupper(trim((string) $charset));
        if ($charset !== '' && $charset !== 'UTF-8' && $charset !== 'US-ASCII') {
            try {
                $converted = mb_convert_encoding($value, 'UTF-8', $charset);
            } catch (\ValueError) {
                $converted = @iconv($charset, 'UTF-8//IGNORE', $value);
            }
            if (is_string($converted)) {
                $value = $converted;
            }
        }

        return mb_scrub($value, 'UTF-8');
    }

    private function decodeHeader(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return mb_scrub(is_string($decoded) ? $decoded : mb_decode_mimeheader($value), 'UTF-8');
    }

    /** @return array{0: ?string, 1: ?string} display name and address of the first sender */
    private function sender(string $value): array
    {
        $decoded = $this->decodeHeader($value);
        if ($decoded === '') {
            return [null, null];
        }
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>/', $decoded, $match)) {
            $name = $this->cleanLine($match[1]);
            $address = $this->cleanLine($match[2]);

            return [$name !== '' ? $name : null, filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null];
        }
        $address = $this->cleanLine(explode(',', $decoded)[0]);

        return [null, filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse(preg_replace('/\s*\([^)]*\)\s*$/', '', $value));
        } catch (\Throwable) {
            return null;
        }
    }

    private function cleanLine(string $value): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? ''), 0, 300);
    }

    private function normalizeNewlines(string $raw): string
    {
        return str_replace(["\r\n", "\r"], "\n", $raw);
    }
}
