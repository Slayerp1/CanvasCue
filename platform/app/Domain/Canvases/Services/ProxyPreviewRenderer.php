<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use RuntimeException;

class ProxyPreviewRenderer
{
    private const MAX_HTML_BYTES = 2_000_000;

    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
    ) {}

    public function render(Canvas $canvas): ProxyPreviewResult
    {
        $fetchResult = $this->targetHttpClient->fetch($canvas->normalized_url);

        if ($fetchResult->status < 200 || $fetchResult->status >= 400) {
            throw new RuntimeException('Target returned an unsupported HTTP status for proxy preview.');
        }

        if (! $this->isHtmlResponse($fetchResult->headers)) {
            throw new RuntimeException('Target did not return an HTML document for proxy preview.');
        }

        if (strlen($fetchResult->body) > self::MAX_HTML_BYTES) {
            throw new RuntimeException('Target HTML is too large for proxy preview.');
        }

        return new ProxyPreviewResult(
            html: $this->rewriteHtml($fetchResult->body, $fetchResult->finalUrl->normalized),
            finalUrl: $fetchResult->finalUrl->normalized,
        );
    }

    /**
     * @param  array<string, array<int, string>>  $headers
     */
    private function isHtmlResponse(array $headers): bool
    {
        $contentTypes = $headers['Content-Type'] ?? $headers['content-type'] ?? [];
        $contentType = strtolower(implode(';', $contentTypes));

        return $contentType === '' || str_contains($contentType, 'text/html') || str_contains($contentType, 'application/xhtml+xml');
    }

    private function rewriteHtml(string $html, string $finalUrl): string
    {
        $baseHref = e($this->baseHref($finalUrl));
        $bridge = <<<'HTML'
<script>
(() => {
  let mode = 'browse';
  let overlay = null;
  let currentSelection = null;

  function createOverlay() {
    overlay = document.createElement('div');
    overlay.id = 'canvascue-hover-overlay';
    overlay.style.position = 'absolute';
    overlay.style.pointerEvents = 'none';
    overlay.style.zIndex = '2147483647';
    overlay.style.boxSizing = 'border-box';
    overlay.style.display = 'none';
    overlay.style.transition = 'all 0.1s ease';
    document.body.appendChild(overlay);
  }

  function getWordRangeAtPoint(x, y) {
    let range = null;
    if (document.caretPositionFromPoint) {
      let pos = document.caretPositionFromPoint(x, y);
      if (pos && pos.offsetNode && pos.offsetNode.nodeType === Node.TEXT_NODE) {
         range = getWordRangeFromTextNode(pos.offsetNode, pos.offset);
      }
    } else if (document.caretRangeFromPoint) {
      let r = document.caretRangeFromPoint(x, y);
      if (r && r.startContainer && r.startContainer.nodeType === Node.TEXT_NODE) {
         range = getWordRangeFromTextNode(r.startContainer, r.startOffset);
      }
    }
    return range;
  }

  function getWordRangeFromTextNode(node, offset) {
    const text = node.nodeValue;
    if (!text || text.trim() === '') return null;
    
    let start = offset;
    while (start > 0 && /\S/.test(text[start - 1])) start--;
    let end = offset;
    while (end < text.length && /\S/.test(text[end])) end++;
    
    if (start === end) return null;
    
    const range = document.createRange();
    range.setStart(node, start);
    range.setEnd(node, end);
    return range;
  }

  function generateSelector(el) {
    if (!el || el.nodeType !== Node.ELEMENT_NODE) return '';
    if (el.id) return '#' + el.id;
    let path = [];
    while (el && el.nodeType === Node.ELEMENT_NODE) {
      let selector = el.nodeName.toLowerCase();
      if (el.id) {
        path.unshift('#' + el.id);
        break;
      } else {
        let sib = el, nth = 1;
        while (sib = sib.previousElementSibling) {
          if (sib.nodeName.toLowerCase() == selector) nth++;
        }
        if (nth != 1) selector += ":nth-of-type("+nth+")";
      }
      path.unshift(selector);
      el = el.parentNode;
    }
    return path.join(" > ");
  }

  const post = (type, extraPayload = {}) => window.parent.postMessage({
    channel: 'canvascue.target-bridge',
    version: 1,
    type,
    payload: {
      href: window.location.href,
      path: window.location.pathname + window.location.search + window.location.hash,
      title: document.title,
      viewport: { width: window.innerWidth, height: window.innerHeight },
      scroll: { x: window.scrollX, y: window.scrollY },
      ...extraPayload
    }
  }, '*');

  window.addEventListener('message', (e) => {
    if (e.data && e.data.channel === 'canvascue.parent' && e.data.type === 'mode:change') {
      mode = e.data.payload.mode;
      if (mode === 'browse' && overlay) {
        overlay.style.display = 'none';
        currentSelection = null;
      }
    }
  });

  window.addEventListener('mousemove', (e) => {
    if (mode !== 'comment') return;
    
    let target = document.elementFromPoint(e.clientX, e.clientY);
    if (!target) return;
    
    let rect = null;
    let text = null;
    let selector = generateSelector(target);

    let range = getWordRangeAtPoint(e.clientX, e.clientY);
    if (range) {
      let clientRect = range.getBoundingClientRect();
      rect = {
        top: clientRect.top + window.scrollY,
        left: clientRect.left + window.scrollX,
        width: clientRect.width,
        height: clientRect.height
      };
      text = range.toString();
    } else {
      let clientRect = target.getBoundingClientRect();
      rect = {
        top: clientRect.top + window.scrollY,
        left: clientRect.left + window.scrollX,
        width: clientRect.width,
        height: clientRect.height
      };
      text = null;
    }

    if (rect) {
      if (!overlay) createOverlay();
      overlay.style.display = 'block';
      overlay.style.top = rect.top + 'px';
      overlay.style.left = rect.left + 'px';
      overlay.style.width = Math.max(rect.width, 10) + 'px';
      overlay.style.height = Math.max(rect.height, 10) + 'px';
      
      if (text) {
          // Word selection style
          overlay.style.border = 'none';
          overlay.style.backgroundColor = 'rgba(37, 99, 255, 0.3)';
          overlay.style.borderRadius = '2px';
      } else {
          // Element selection style
          overlay.style.border = '2px solid #10b981'; // emerald-500
          overlay.style.backgroundColor = 'rgba(16, 185, 129, 0.1)';
          overlay.style.borderRadius = '4px';
      }
      
      currentSelection = {
        rect: {
          x: rect.left,
          y: rect.top,
          width: rect.width,
          height: rect.height
        },
        text,
        selector
      };
    }
  });

  window.addEventListener('click', (e) => {
    if (mode === 'comment') {
      e.preventDefault();
      e.stopPropagation();
      if (currentSelection) {
        post('target:click', { selection: currentSelection });
      } else {
        post('target:click', { 
          selection: {
            rect: { x: e.clientX + window.scrollX, y: e.clientY + window.scrollY, width: 0, height: 0 },
            text: null,
            selector: ''
          }
        });
      }
    }
  }, true);

  window.addEventListener('load', () => post('target:ready'));
  window.addEventListener('resize', () => post('target:viewport'));
  window.addEventListener('scroll', () => post('target:scroll'), { passive: true });
})();
</script>
HTML;

        $injection = "<base href=\"{$baseHref}\">\n{$bridge}";

        $html = $this->rewriteResourceUrls($html, $finalUrl);

        if (preg_match('/<head\\b[^>]*>/i', $html) === 1) {
            return preg_replace('/<head\\b([^>]*)>/i', "<head$1>\n{$injection}", $html, 1) ?? $html;
        }

        return "<!doctype html><html><head>{$injection}</head><body>{$html}</body></html>";
    }

    private function rewriteResourceUrls(string $html, string $finalUrl): string
    {
        // Simple regex approach to rewrite src and href for common assets.
        // A full robust implementation would use a proper DOM parser like DOMDocument, 
        // but this works for the proxy MVP.
        return preg_replace_callback(
            '/<(link|script|img)\s+[^>]*(href|src)=["\']?([^"\'>\s]+)["\']?[^>]*>/i',
            function ($matches) use ($finalUrl) {
                $tag = $matches[0];
                $urlAttr = $matches[3];

                if (str_starts_with($urlAttr, 'data:') || str_starts_with($urlAttr, 'blob:')) {
                    return $tag;
                }

                $absoluteUrl = $this->resolveAbsoluteUrl($urlAttr, $finalUrl);
                $proxiedUrl = route('proxy.resource', ['url' => $absoluteUrl]);

                return str_replace($urlAttr, $proxiedUrl, $tag);
            },
            $html
        ) ?? $html;
    }

    private function resolveAbsoluteUrl(string $url, string $baseUrl): string
    {
        if (parse_url($url, PHP_URL_SCHEME) !== null) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?? 'https';
            return "{$scheme}:{$url}";
        }

        $baseParts = parse_url($baseUrl);
        $scheme = $baseParts['scheme'] ?? 'https';
        $host = $baseParts['host'] ?? '';
        $port = isset($baseParts['port']) ? ":{$baseParts['port']}" : '';
        $base = "{$scheme}://{$host}{$port}";

        if (str_starts_with($url, '/')) {
            return "{$base}{$url}";
        }

        $path = $baseParts['path'] ?? '/';
        $dir = str_ends_with($path, '/') ? $path : dirname($path) . '/';

        return "{$base}{$dir}{$url}";
    }

    private function baseHref(string $finalUrl): string
    {
        $parts = parse_url($finalUrl);

        if (! isset($parts['scheme'], $parts['host'])) {
            return $finalUrl;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $directory = str_ends_with($path, '/') ? $path : dirname($path).'/';

        return "{$parts['scheme']}://{$parts['host']}{$port}{$directory}";
    }
}
