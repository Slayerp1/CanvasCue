<?php

namespace App\Domain\Canvases\Email;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Cleans untrusted email HTML with an allow-list (ADR-010). It is one layer of three: the served
 * document also has a strict CSP, and the review page frames it in a sandbox without scripts.
 * Remote resources are dropped, so opening an email never contacts the sender's servers.
 */
class EmailHtmlSanitizer
{
    /** Removed together with everything inside them. */
    private const DROP = [
        'script', 'noscript', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button',
        'select', 'option', 'textarea', 'base', 'link', 'meta', 'svg', 'math', 'template', 'portal', 'audio', 'video',
        'source', 'track', 'canvas', 'dialog', 'title', 'param', 'xml',
    ];

    /** Attributes that may point at a resource; all removed except `href` (checked) and image `src` (data: only). */
    private const URL_ATTRIBUTES = ['src', 'srcset', 'background', 'poster', 'action', 'formaction', 'lowsrc', 'dynsrc', 'longdesc', 'cite', 'ping', 'xlink:href', 'data'];

    private const SAFE_LINK = '#^(https?:|mailto:|tel:|\#)#i';

    private const SAFE_IMAGE_DATA = '#^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$#i';

    /**
     * @param  array<string, array{mime: string, data: string}>  $inlineImages  by Content-ID, shown as data: URIs
     * @return array{body: string, styles: string, blockedImages: int}
     */
    public function sanitize(string $html, array $inlineImages = []): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        foreach (self::DROP as $tag) {
            foreach (iterator_to_array($xpath->query('//'.$tag) ?: []) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
        foreach (iterator_to_array($xpath->query('//comment() | //processing-instruction()') ?: []) as $node) {
            $node->parentNode?->removeChild($node);
        }

        $styles = [];
        foreach (iterator_to_array($xpath->query('//style') ?: []) as $style) {
            $styles[] = $this->cleanCss((string) $style->textContent);
            $style->parentNode?->removeChild($style);
        }

        $blocked = 0;
        foreach (iterator_to_array($xpath->query('//*') ?: []) as $element) {
            if ($element instanceof DOMElement) {
                $blocked += $this->cleanElement($element, $inlineImages);
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);

        return [
            'body' => $body instanceof DOMNode ? $this->innerHtml($document, $body) : '',
            'styles' => implode("\n", array_filter($styles)),
            'blockedImages' => $blocked,
        ];
    }

    /** @param  array<string, array{mime: string, data: string}>  $inlineImages */
    private function cleanElement(DOMElement $element, array $inlineImages): int
    {
        $blocked = 0;
        $isImage = strtolower($element->tagName) === 'img';

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = trim((string) $attribute->nodeValue);

            if (str_starts_with($name, 'on') || in_array($name, ['formaction', 'srcdoc', 'http-equiv'], true)) {
                $element->removeAttribute($attribute->nodeName);
            } elseif ($name === 'style') {
                $element->setAttribute('style', $this->cleanCss($value));
            } elseif ($name === 'href') {
                if (! preg_match(self::SAFE_LINK, $value)) {
                    $element->removeAttribute($attribute->nodeName);
                }
            } elseif ($isImage && $name === 'src') {
                $source = $this->inlineSource($value, $inlineImages);
                if ($source === null) {
                    $element->removeAttribute('src');
                    $element->setAttribute('data-blocked', 'remote');
                    $blocked++;
                } else {
                    $element->setAttribute('src', $source);
                }
            } elseif (in_array($name, self::URL_ATTRIBUTES, true)) {
                $element->removeAttribute($attribute->nodeName);
            }
        }

        if (strtolower($element->tagName) === 'a' && $element->hasAttribute('href')) {
            $element->setAttribute('target', '_blank');
            $element->setAttribute('rel', 'noopener noreferrer');
        }

        return $blocked;
    }

    /** @param  array<string, array{mime: string, data: string}>  $inlineImages */
    private function inlineSource(string $value, array $inlineImages): ?string
    {
        if (preg_match('/^cid:(.+)$/i', $value, $match)) {
            $image = $inlineImages[trim(rawurldecode($match[1]), '<> ')] ?? null;

            return $image === null ? null : 'data:'.$image['mime'].';base64,'.base64_encode($image['data']);
        }

        return preg_match(self::SAFE_IMAGE_DATA, $value) ? $value : null;
    }

    /** Drops anything in CSS that can load or run something: url(), @import, expression(), behaviors, bindings. */
    private function cleanCss(string $css): string
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? '';
        // Decode escapes first, so disguised forms such as "u\72l(" or "@\69mport" are caught below.
        $css = preg_replace_callback('/\\\\([0-9a-f]{1,6})\s?/i', fn (array $m) => mb_chr((int) hexdec($m[1])) ?: '', $css) ?? '';
        $css = preg_replace('/\\\\(.)/s', '$1', $css) ?? '';
        // No "<" at all, so the CSS can never close the <style> element it is placed in.
        $css = str_replace('<', '', $css);
        $css = preg_replace('/@import[^;]*;?/i', '', $css) ?? '';
        $css = preg_replace('/@font-face\s*\{[^}]*\}/i', '', $css) ?? '';
        // url(...) including nested parentheses inside it, e.g. url(javascript:alert(1)).
        $css = preg_replace('/url\s*\((?:[^()]|\([^()]*\))*\)/i', 'none', $css) ?? '';
        $css = preg_replace('/(expression|behaviou?r|-moz-binding|javascript)\s*[:(][^;}]*/i', '', $css) ?? '';
        // image-set("…") loads images without url().
        $css = preg_replace('/(-webkit-)?image-set\s*\([^;}]*/i', 'none', $css) ?? '';

        return trim($css);
    }

    private function innerHtml(DOMDocument $document, DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }
}
