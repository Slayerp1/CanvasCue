<?php

namespace App\Domain\Canvases\Services;

/**
 * Script injected into proxied target pages. It reports navigation, scroll and
 * comment-mode clicks to the review shell via postMessage (plan §13.4).
 */
class TargetBridgeScript
{
    public static function html(): string
    {
        return <<<'HTML'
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
    if (!e.data || e.data.channel !== 'canvascue.parent') return;

    if (e.data.type === 'scroll:by') {
      const payload = e.data.payload || {};
      const x = Number.isFinite(payload.x) ? Math.max(-4000, Math.min(4000, payload.x)) : 0;
      const y = Number.isFinite(payload.y) ? Math.max(-4000, Math.min(4000, payload.y)) : 0;
      const beforeX = window.scrollX;
      const beforeY = window.scrollY;
      window.scrollBy({ left: x, top: y, behavior: 'auto' });
      if (window.scrollX !== beforeX || window.scrollY !== beforeY || document.readyState !== 'loading') {
        post('target:scroll', { appliedWheel: true });
      }
      return;
    }

    if (e.data.type === 'bridge:init') {
      post('target:ready');
      return;
    }

    if (e.data.type === 'mode:change') {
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

  post('target:ready');
  document.addEventListener('DOMContentLoaded', () => post('target:ready'), { once: true });
  window.addEventListener('load', () => post('target:ready'), { once: true });
  window.addEventListener('resize', () => post('target:viewport'));
  window.addEventListener('scroll', () => post('target:scroll'), { passive: true });
})();
</script>
HTML;
    }
}
