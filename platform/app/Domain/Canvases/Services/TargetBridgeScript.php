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

  // A selector that matches exactly the clicked element: the nearest unique id, then
  // tag:nth-of-type(n) for every step whose parent has more than one child of that tag.
  function generateSelector(el) {
    if (!el || el.nodeType !== Node.ELEMENT_NODE) return '';
    const esc = (value) => (window.CSS && CSS.escape ? CSS.escape(value) : String(value).replace(/[^a-zA-Z0-9_-]/g, '\\$&'));
    const uniqueId = (node) => {
      if (!node.id) return false;
      try { return document.querySelectorAll('#' + esc(node.id)).length === 1; } catch (e) { return false; }
    };
    const path = [];
    while (el && el.nodeType === Node.ELEMENT_NODE) {
      if (uniqueId(el)) {
        path.unshift('#' + esc(el.id));
        break;
      }
      let selector = el.nodeName.toLowerCase();
      const parent = el.parentElement;
      if (parent) {
        const sameTag = Array.prototype.filter.call(parent.children, (child) => child.nodeName === el.nodeName);
        if (sameTag.length > 1) selector += ':nth-of-type(' + (sameTag.indexOf(el) + 1) + ')';
      }
      path.unshift(selector);
      el = parent;
    }
    return path.join(' > ');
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
      setCommentCursor(mode === 'comment');
      if (mode === 'browse' && overlay) {
        overlay.style.display = 'none';
        currentSelection = null;
      }
    }
  });

  // CanvasCue's comment cursor over the whole page while commenting (original design, see comment-cursor.ts).
  const COMMENT_CURSOR = 'url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2232%22%20height%3D%2232%22%20viewBox%3D%220%200%2032%2032%22%3E%3Cpath%20d%3D%22M6%203h19a4%204%200%200%201%204%204v12a4%204%200%200%201-4%204H13l-8%207v-7.4A4%204%200%200%201%202%2019V7a4%204%200%200%201%204-4z%22%20fill%3D%22%230F766E%22%20stroke%3D%22%23fff%22%20stroke-width%3D%222%22%2F%3E%3Cpath%20d%3D%22M15.5%208v10M10.5%2013h10%22%20stroke%3D%22%23fff%22%20stroke-width%3D%222.4%22%20stroke-linecap%3D%22round%22%2F%3E%3C%2Fsvg%3E") 5 30, crosshair';
  function setCommentCursor(on) {
    let style = document.getElementById('canvascue-comment-cursor');
    if (!on) { if (style) style.remove(); return; }
    if (!style) {
      style = document.createElement('style');
      style.id = 'canvascue-comment-cursor';
      style.textContent = 'html, html * { cursor: ' + COMMENT_CURSOR + ' !important; }';
      (document.head || document.documentElement).appendChild(style);
    }
  }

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

  // Describe the clicked element so a pin can follow it: selector, the click's offset within
  // the element, the absolute document point, and a short text snippet (never form values).
  function describeElementAnchor(el, clientX, clientY) {
    const doc = { x: clientX + window.scrollX, y: clientY + window.scrollY };
    if (!el || el.nodeType !== Node.ELEMENT_NODE || el === document.documentElement || el === document.body) {
      return { selector: '', offset: null, document: doc, text: null };
    }
    const r = el.getBoundingClientRect();
    const tag = el.nodeName.toLowerCase();
    const isField = tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
    const rawText = isField ? null : (currentSelection && currentSelection.text) || (el.innerText || el.textContent || '');
    return {
      selector: generateSelector(el),
      offset: {
        x: r.width > 0 ? Math.min(1, Math.max(0, (clientX - r.left) / r.width)) : 0.5,
        y: r.height > 0 ? Math.min(1, Math.max(0, (clientY - r.top) / r.height)) : 0.5,
      },
      document: doc,
      text: rawText ? String(rawText).replace(/\s+/g, ' ').trim().slice(0, 160) || null : null,
      // Full text of a plain text element (headings, paragraphs, buttons...), for "Suggest text changes".
      editableText: isField ? null : editableTextOf(el),
    };
  }

  const INLINE_TAGS = new Set(['A', 'ABBR', 'B', 'BR', 'CITE', 'CODE', 'EM', 'I', 'MARK', 'S', 'SMALL', 'SPAN', 'STRONG', 'SUB', 'SUP', 'TIME', 'U']);
  function editableTextOf(el) {
    if (!el || !el.children) return null;
    for (const child of el.children) {
      if (!INLINE_TAGS.has(child.nodeName)) return null; // contains blocks, images, etc.
    }
    const text = String(el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
    return text && text.length <= 2000 ? text : null;
  }

  // Live preview of a suggested text change: swap in plain text (never HTML) and restore on clear.
  const previews = new Map();
  function previewText(selector, text) {
    let el = null;
    try { el = selector ? document.querySelector(selector) : null; } catch (err) { el = null; }
    if (!el || editableTextOf(el) === null) return;
    if (!previews.has(el)) previews.set(el, { nodes: Array.from(el.childNodes).map((n) => n.cloneNode(true)), outline: el.style.outline });
    el.textContent = String(text).slice(0, 2000);
    el.style.outline = '2px dashed #0F766E';
  }
  function clearPreviews() {
    previews.forEach((saved, el) => {
      el.replaceChildren(...saved.nodes);
      el.style.outline = saved.outline;
    });
    previews.clear();
  }

  window.addEventListener('click', (e) => {
    if (mode !== 'comment') return;
    e.preventDefault();
    e.stopPropagation();
    const el = e.target && e.target.nodeType === Node.ELEMENT_NODE ? e.target : document.elementFromPoint(e.clientX, e.clientY);
    post('target:click', {
      point: { x: e.clientX, y: e.clientY },
      selection: describeElementAnchor(el, e.clientX, e.clientY),
    });
  }, true);

  // Live pin positions: the review shell sends the anchors for this page; we resolve each to its
  // current on-screen point (element first, document point as fallback) and report back whenever
  // the page scrolls, resizes or its layout changes.
  let anchors = [];
  let anchorFrame = 0;
  function resolveAnchors() {
    anchorFrame = 0;
    if (anchors.length === 0) return;
    const positions = anchors.map((a) => {
      let el = null;
      if (a.selector) {
        try { el = document.querySelector(a.selector); } catch (_) { el = null; }
      }
      if (el) {
        const r = el.getBoundingClientRect();
        if (r.width > 0 || r.height > 0) {
          return { id: a.id, x: r.left + a.offsetX * r.width, y: r.top + a.offsetY * r.height, resolved: true };
        }
      }
      if (a.docX !== null && a.docY !== null) {
        return { id: a.id, x: a.docX - window.scrollX, y: a.docY - window.scrollY, resolved: false };
      }
      return { id: a.id, x: null, y: null, resolved: false };
    });
    post('target:anchors', { positions });
    updateSpotlight();
  }
  // Spotlight: dim the page around the focused comment's element (pointer-events none, so clicks pass through).
  let focusId = null;
  let spotlight = null;
  function focusedElement() {
    const a = focusId ? anchors.find((x) => x.id === focusId) : null;
    if (!a || !a.selector) return null;
    try { return document.querySelector(a.selector); } catch (_) { return null; }
  }
  function updateSpotlight() {
    const el = focusedElement();
    if (!el) { if (spotlight) spotlight.style.display = 'none'; return; }
    if (!spotlight) {
      spotlight = document.createElement('div');
      spotlight.id = 'canvascue-spotlight';
      Object.assign(spotlight.style, {
        position: 'fixed', pointerEvents: 'none', zIndex: '2147483646', borderRadius: '6px',
        boxShadow: '0 0 0 2px #2563ff, 0 0 0 100vmax rgba(15, 23, 42, 0.32)', transition: 'all 0.15s ease',
      });
      document.documentElement.appendChild(spotlight);
    }
    const r = el.getBoundingClientRect();
    Object.assign(spotlight.style, { display: 'block', left: (r.left - 4) + 'px', top: (r.top - 4) + 'px', width: (r.width + 8) + 'px', height: (r.height + 8) + 'px' });
  }
  let focusPending = false;
  function focusAnchor(id) {
    focusId = id;
    // The pin list may arrive after the focus request; scroll once it does.
    focusPending = !!id && !anchors.some((x) => x.id === id);
    const a = id ? anchors.find((x) => x.id === id) : null;
    const el = focusedElement();
    if (el) {
      el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
    } else if (a && a.docY !== null) {
      window.scrollTo({ top: Math.max(0, a.docY - window.innerHeight / 2), behavior: 'smooth' });
    }
    updateSpotlight();
    scheduleAnchors();
  }

  function scheduleAnchors() {
    if (!anchorFrame) anchorFrame = requestAnimationFrame(resolveAnchors);
  }
  const num = (v, fallback) => (typeof v === 'number' && Number.isFinite(v) ? v : fallback);
  window.addEventListener('message', (e) => {
    if (e.source !== window.parent || !e.data || e.data.channel !== 'canvascue.parent') return;
    if (e.data.type === 'anchor:focus') {
      const id = e.data.payload && typeof e.data.payload.id === 'string' ? e.data.payload.id.slice(0, 64) : null;
      focusAnchor(id);
      return;
    }
    if (e.data.type === 'suggest:preview') {
      const p = e.data.payload || {};
      if (typeof p.selector === 'string' && typeof p.text === 'string') previewText(p.selector.slice(0, 1024), p.text);
      return;
    }
    if (e.data.type === 'suggest:clear') {
      clearPreviews();
      return;
    }
    if (e.data.type !== 'anchors:set') return;
    const list = Array.isArray(e.data.payload && e.data.payload.anchors) ? e.data.payload.anchors.slice(0, 500) : [];
    anchors = list
      .filter((a) => a && typeof a.id === 'string')
      .map((a) => ({
        id: a.id.slice(0, 64),
        selector: typeof a.selector === 'string' ? a.selector.slice(0, 1024) : '',
        offsetX: Math.min(1, Math.max(0, num(a.offset && a.offset.x, 0.5))),
        offsetY: Math.min(1, Math.max(0, num(a.offset && a.offset.y, 0.5))),
        docX: a.document ? num(a.document.x, null) : null,
        docY: a.document ? num(a.document.y, null) : null,
      }));
    if (focusPending && focusId) {
      focusAnchor(focusId);
      return;
    }
    resolveAnchors();
  });
  window.addEventListener('scroll', scheduleAnchors, { passive: true, capture: true });
  window.addEventListener('resize', scheduleAnchors);
  window.addEventListener('load', scheduleAnchors, true); // images and fonts shift layout as they load
  // Ignore our own hover-highlight changes; react to real page layout changes.
  new MutationObserver((records) => { if (records.some((r) => r.target !== overlay && r.target !== spotlight)) scheduleAnchors(); }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, characterData: true });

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
