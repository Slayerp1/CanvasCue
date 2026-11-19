<?php

namespace App\Domain\LinkScanner;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Finds the http(s) links on an HTML page, with their text and a CSS selector for the comment pin. */
class ExtractPageLinks
{
    /**
     * @return list<array{url: string, text: string|null, selector: string}>
     */
    public function handle(string $html, string $pageUrl, int $limit = 80): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $base = $pageUrl;
        $baseElement = (new DOMXPath($document))->query('//base[@href]')->item(0);
        if ($baseElement instanceof DOMElement) {
            $base = $this->resolve($pageUrl, $baseElement->getAttribute('href')) ?? $pageUrl;
        }

        $links = [];
        $seen = [];
        foreach ($document->getElementsByTagName('a') as $anchor) {
            if (! $anchor instanceof DOMElement) {
                continue;
            }
            $url = $this->resolve($base, trim($anchor->getAttribute('href')));
            if ($url === null || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $text = trim(preg_replace('/\s+/u', ' ', $anchor->textContent) ?? '');
            if ($text === '') {
                $text = trim($anchor->getAttribute('aria-label') ?: $anchor->getAttribute('title'));
            }
            $links[] = ['url' => $url, 'text' => $text !== '' ? mb_substr($text, 0, 160) : null, 'selector' => $this->selector($anchor)];
            if (count($links) >= $limit) {
                break;
            }
        }

        return $links;
    }

    /** Absolute http(s) URL without its fragment, or null for mailto:, tel:, javascript:, in-page anchors and junk. */
    public function resolve(string $base, string $href): ?string
    {
        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|sms|javascript|data|blob|about):/i', $href)) {
            return null;
        }

        $parts = parse_url($base);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = strtolower($parts['scheme']).'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            $absolute = $href;
        } elseif (str_starts_with($href, '//')) {
            $absolute = strtolower($parts['scheme']).':'.$href;
        } elseif (str_starts_with($href, '/')) {
            $absolute = $origin.$href;
        } elseif (str_starts_with($href, '?')) {
            $absolute = $origin.($parts['path'] ?? '/').$href;
        } else {
            $directory = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/') ?: '/';
            $absolute = $origin.$this->removeDotSegments($directory.$href);
        }

        $absolute = preg_replace('/#.*$/', '', $absolute) ?? $absolute;
        $scheme = strtolower((string) parse_url($absolute, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && strlen($absolute) <= 2048 ? $absolute : null;
    }

    private function removeDotSegments(string $path): string
    {
        $query = '';
        if (($position = strcspn($path, '?')) < strlen($path)) {
            $query = substr($path, $position);
            $path = substr($path, 0, $position);
        }
        $output = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($output);
            } elseif ($segment !== '.') {
                $output[] = $segment;
            }
        }
        $result = implode('/', $output);

        return (str_starts_with($result, '/') ? $result : '/'.$result).$query;
    }

    /** A short CSS path: the nearest id, then tag:nth-of-type steps down to the link. */
    private function selector(DOMElement $element): string
    {
        $steps = [];
        $node = $element;
        while ($node instanceof DOMElement && strtolower($node->tagName) !== 'html') {
            $id = $node->getAttribute('id');
            if ($id !== '' && preg_match('/^[A-Za-z][\w-]*$/', $id)) {
                array_unshift($steps, '#'.$id);
                break;
            }
            $tag = strtolower($node->tagName);
            $index = 1;
            for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
                if ($sibling instanceof DOMElement && strtolower($sibling->tagName) === $tag) {
                    $index++;
                }
            }
            array_unshift($steps, $tag === 'body' ? 'body' : "{$tag}:nth-of-type({$index})");
            $node = $node->parentNode;
        }

        return mb_substr(implode(' > ', $steps), 0, 1024);
    }
}
