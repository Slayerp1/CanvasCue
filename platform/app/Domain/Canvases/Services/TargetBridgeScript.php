<?php

namespace App\Domain\Canvases\Services;

/**
 * Script injected into proxied target pages. It reports navigation, comment-mode clicks and live pin
 * positions to the review shell via postMessage (plan §13.4).
 *
 * Performance model (docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md):
 * - Pin positions come from one requestAnimationFrame loop over cached elements, and only the
 *   entries that moved are posted. The page is never listened to for scroll; anything that moves an
 *   element (native scroll, transform scrollers, CSS animation, late images) is picked up next frame.
 * - The comment-mode hover box is updated at most once per frame with a compositor-only transform.
 *   Selectors and text are computed only on click.
 * - In comment mode the page's own pointer handlers never see the reviewer's clicks.
 */
class TargetBridgeScript
{
    public static function html(): string
    {
        return <<<'HTML'
<script>
(() => {
  let mode = 'browse';
  const DRAFT_ID = '__draft';

  const post = (type, extraPayload = {}) => window.parent.postMessage({
    channel: 'canvascue.target-bridge',
    version: 1,
    type,
    payload: {
      href: window.location.href,
      path: currentPath(),
      title: document.title,
      viewport: { width: window.innerWidth, height: window.innerHeight },
      scroll: { x: window.scrollX, y: window.scrollY },
      ...extraPayload
    }
  }, '*');

  function currentPath() {
    return window.location.pathname + window.location.search + window.location.hash;
  }

  // ---------------------------------------------------------------- hover highlight (comment mode)

  let overlay = null;
  function hoverOverlay() {
    if (overlay) return overlay;
    overlay = document.createElement('div');
    overlay.id = 'canvascue-hover-overlay';
    Object.assign(overlay.style, {
      position: 'fixed', left: '0', top: '0', width: '0', height: '0', pointerEvents: 'none',
      zIndex: '2147483647', boxSizing: 'border-box', display: 'none', willChange: 'transform',
    });
    document.documentElement.appendChild(overlay);
    return overlay;
  }

  function getWordRangeAtPoint(x, y) {
    let node = null;
    let offset = 0;
    if (document.caretPositionFromPoint) {
      const pos = document.caretPositionFromPoint(x, y);
      if (pos) { node = pos.offsetNode; offset = pos.offset; }
    } else if (document.caretRangeFromPoint) {
      const r = document.caretRangeFromPoint(x, y);
      if (r) { node = r.startContainer; offset = r.startOffset; }
    }
    if (!node || node.nodeType !== Node.TEXT_NODE) return null;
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
    // caretPositionFromPoint snaps to the nearest text even when the pointer is beside it.
    const rect = range.getBoundingClientRect();
    if (x < rect.left - 2 || x > rect.right + 2 || y < rect.top - 2 || y > rect.bottom + 2) return null;
    return range;
  }

  let hoverPoint = null;
  let hoverFrame = 0;
  let hoverKind = null;
  function scheduleHover() {
    if (!hoverFrame) hoverFrame = requestAnimationFrame(paintHover);
  }
  function hideHover() {
    if (overlay) overlay.style.display = 'none';
  }
  function paintHover() {
    hoverFrame = 0;
    if (mode !== 'comment' || !hoverPoint) { hideHover(); return; }
    const target = document.elementFromPoint(hoverPoint.x, hoverPoint.y);
    if (!target || target === document.documentElement || target === document.body) { hideHover(); return; }
    const range = getWordRangeAtPoint(hoverPoint.x, hoverPoint.y);
    const r = (range || target).getBoundingClientRect();
    const box = hoverOverlay();
    const kind = range ? 'word' : 'element';
    if (kind !== hoverKind) {
      hoverKind = kind;
      Object.assign(box.style, kind === 'word'
        ? { border: 'none', backgroundColor: 'rgba(37, 99, 255, 0.3)', borderRadius: '2px' }
        : { border: '2px solid #10b981', backgroundColor: 'rgba(16, 185, 129, 0.1)', borderRadius: '4px' });
    }
    box.style.transform = 'translate3d(' + r.left + 'px,' + r.top + 'px,0)';
    box.style.width = Math.max(r.width, 10) + 'px';
    box.style.height = Math.max(r.height, 10) + 'px';
    box.style.display = 'block';
  }

  window.addEventListener('mousemove', (e) => {
    if (mode !== 'comment') return;
    hoverPoint = { x: e.clientX, y: e.clientY };
    scheduleHover();
  }, { passive: true, capture: true });
  // Content moves under a still pointer while scrolling: re-check what is under it.
  window.addEventListener('scroll', () => { if (mode === 'comment' && hoverPoint) scheduleHover(); }, { passive: true, capture: true });
  document.addEventListener('mouseout', (e) => { if (!e.relatedTarget) { hoverPoint = null; hideHover(); } }, true);

  // ---------------------------------------------------------------- anchors for new comments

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

  const INLINE_TAGS = new Set(['A', 'ABBR', 'B', 'BR', 'CITE', 'CODE', 'EM', 'I', 'MARK', 'S', 'SMALL', 'SPAN', 'STRONG', 'SUB', 'SUP', 'TIME', 'U']);
  function editableTextOf(el) {
    if (!el || !el.children) return null;
    for (const child of el.children) {
      if (!INLINE_TAGS.has(child.nodeName)) return null; // contains blocks, images, etc.
    }
    const text = String(el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
    return text && text.length <= 2000 ? text : null;
  }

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
    const word = isField ? null : getWordRangeAtPoint(clientX, clientY);
    const rawText = isField ? null : (word && word.toString()) || (el.innerText || el.textContent || '');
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

  // In comment mode the reviewer's pointer belongs to CanvasCue: the page's own handlers (menus,
  // sliders, links, forms) never see it. Touch is left alone so phones can still scroll.
  ['pointerdown', 'pointerup', 'mousedown', 'mouseup', 'dblclick', 'auxclick', 'submit'].forEach((type) => {
    window.addEventListener(type, (e) => {
      if (mode !== 'comment') return;
      e.preventDefault();
      e.stopImmediatePropagation();
    }, true);
  });

  window.addEventListener('click', (e) => {
    if (mode !== 'comment') return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (!e.isTrusted) return; // the page's own scripted clicks never create comments
    const el = e.target && e.target.nodeType === Node.ELEMENT_NODE ? e.target : document.elementFromPoint(e.clientX, e.clientY);
    post('target:click', {
      point: { x: e.clientX, y: e.clientY },
      selection: describeElementAnchor(el, e.clientX, e.clientY),
    });
  }, true);

  // Review shortcuts keep working while the page has keyboard focus.
  window.addEventListener('keydown', (e) => {
    if (e.altKey && !e.metaKey && !e.ctrlKey && e.code === 'KeyC') {
      e.preventDefault();
      e.stopImmediatePropagation();
      post('target:key', { key: 'toggle-mode' });
      return;
    }
    if (e.key === 'Escape' && mode === 'comment') post('target:key', { key: 'escape' });
  }, true);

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

  // ---------------------------------------------------------------- "Suggest text changes" preview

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

  // ---------------------------------------------------------------- live pin positions

  // Anchors for this page (from the review shell) plus the draft being written. Each keeps a cached
  // element so the per-frame work is one getBoundingClientRect per pin.
  let anchors = [];
  let draft = null;
  let lastSent = new Map();
  let sendFull = true;
  let lastResolveAll = 0;
  let lastResolveMissing = 0;
  let lastViewport = '';
  let lastPath = currentPath();
  let loopRunning = false;

  function lookup(selector) {
    if (!selector) return null;
    try { return document.querySelector(selector); } catch (_) { return null; }
  }
  function resolveElement(a, force) {
    if (force || !a.el || !a.el.isConnected) a.el = lookup(a.selector);
    return a.el;
  }
  function positionOf(a) {
    const el = a.el;
    if (el) {
      const r = el.getBoundingClientRect();
      if (r.width > 0 || r.height > 0) {
        return { id: a.id, x: Math.round((r.left + a.offsetX * r.width) * 2) / 2, y: Math.round((r.top + a.offsetY * r.height) * 2) / 2, resolved: true };
      }
    }
    if (a.docX !== null && a.docY !== null) {
      return { id: a.id, x: a.docX - window.scrollX, y: a.docY - window.scrollY, resolved: false };
    }
    return { id: a.id, x: null, y: null, resolved: false };
  }
  function samePosition(a, b) {
    return a && b && a.x === b.x && a.y === b.y && a.resolved === b.resolved;
  }

  function measure() {
    const now = performance.now();
    // Elements replaced by the page (SPA re-renders, carousels) are looked up again: missing ones
    // every 150 ms (not every frame), and every selector once a second in case it now matches another node.
    const resolveMissing = now - lastResolveMissing > 150;
    const resolveAll = now - lastResolveAll > 1000;
    if (resolveMissing) lastResolveMissing = now;
    if (resolveAll) lastResolveAll = now;
    const tracked = draft ? anchors.concat([draft]) : anchors;

    const viewportKey = window.innerWidth + 'x' + window.innerHeight;
    if (viewportKey !== lastViewport) {
      lastViewport = viewportKey;
      sendFull = true;
    }
    checkPath();

    const changes = [];
    const full = sendFull;
    for (const a of tracked) {
      if (resolveAll || (resolveMissing && (!a.el || !a.el.isConnected))) resolveElement(a, resolveAll);
      const p = positionOf(a);
      if (full || !samePosition(lastSent.get(a.id), p)) {
        changes.push(p);
        lastSent.set(a.id, p);
      }
    }
    if (full) {
      sendFull = false;
      post('target:anchors', { positions: changes, full: true });
    } else if (changes.length > 0) {
      post('target:anchors', { positions: changes, full: false });
    }
    updateSpotlight();
  }

  // The review shell follows in-page (SPA) navigation. Checked every frame while pins are tracked,
  // and on a slow timer otherwise, so pushState-based routers need no patching.
  function checkPath() {
    const path = currentPath();
    if (path === lastPath) return;
    lastPath = path;
    post('target:viewport');
  }
  window.setInterval(checkPath, 500);
  window.addEventListener('popstate', checkPath);
  window.addEventListener('hashchange', checkPath);

  function wantLoop() {
    return anchors.length > 0 || draft !== null || focusId !== null;
  }
  function tick() {
    if (!wantLoop()) { loopRunning = false; return; }
    measure();
    requestAnimationFrame(tick);
  }
  function ensureLoop() {
    if (loopRunning || !wantLoop()) return;
    loopRunning = true;
    requestAnimationFrame(tick);
  }

  const num = (v, fallback) => (typeof v === 'number' && Number.isFinite(v) ? v : fallback);
  function toAnchor(a, id) {
    return {
      id,
      selector: typeof a.selector === 'string' ? a.selector.slice(0, 1024) : '',
      offsetX: Math.min(1, Math.max(0, num(a.offset && a.offset.x, 0.5))),
      offsetY: Math.min(1, Math.max(0, num(a.offset && a.offset.y, 0.5))),
      docX: a.document ? num(a.document.x, null) : null,
      docY: a.document ? num(a.document.y, null) : null,
      el: null,
    };
  }

  // ---------------------------------------------------------------- focus + spotlight

  // Spotlight: dim the page around the focused comment's element (pointer-events none, so clicks pass through).
  let focusId = null;
  let focusPending = false;
  let spotlight = null;
  let spotlightKey = '';
  function focusedAnchor() {
    return focusId ? anchors.find((x) => x.id === focusId) || null : null;
  }
  function updateSpotlight() {
    const a = focusedAnchor();
    const el = a ? resolveElement(a, false) : null;
    if (!el) {
      if (spotlight && spotlightKey !== 'hidden') { spotlight.style.display = 'none'; spotlightKey = 'hidden'; }
      return;
    }
    if (!spotlight) {
      spotlight = document.createElement('div');
      spotlight.id = 'canvascue-spotlight';
      Object.assign(spotlight.style, {
        position: 'fixed', left: '0', top: '0', pointerEvents: 'none', zIndex: '2147483646', borderRadius: '6px',
        boxShadow: '0 0 0 2px #2563ff, 0 0 0 100vmax rgba(15, 23, 42, 0.32)', willChange: 'transform',
      });
      document.documentElement.appendChild(spotlight);
    }
    const r = el.getBoundingClientRect();
    const key = r.left + ',' + r.top + ',' + r.width + ',' + r.height;
    if (key === spotlightKey) return;
    spotlightKey = key;
    spotlight.style.display = 'block';
    spotlight.style.transform = 'translate3d(' + (r.left - 4) + 'px,' + (r.top - 4) + 'px,0)';
    spotlight.style.width = (r.width + 8) + 'px';
    spotlight.style.height = (r.height + 8) + 'px';
  }
  function focusAnchor(id) {
    focusId = id;
    // The pin list may arrive after the focus request; scroll once it does.
    focusPending = !!id && !anchors.some((x) => x.id === id);
    const a = focusedAnchor();
    const el = a ? resolveElement(a, true) : null;
    if (el) {
      el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
    } else if (a && a.docY !== null) {
      window.scrollTo({ top: Math.max(0, a.docY - window.innerHeight / 2), behavior: 'smooth' });
    }
    updateSpotlight();
    ensureLoop();
  }

  // ---------------------------------------------------------------- messages from the review shell

  window.addEventListener('message', (e) => {
    if (e.source !== window.parent || !e.data || e.data.channel !== 'canvascue.parent') return;
    const type = e.data.type;
    const payload = e.data.payload || {};

    if (type === 'scroll:by') {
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
    if (type === 'bridge:init') {
      post('target:ready');
      return;
    }
    if (type === 'mode:change') {
      mode = payload.mode === 'comment' ? 'comment' : 'browse';
      setCommentCursor(mode === 'comment');
      if (mode === 'browse') { hoverPoint = null; hideHover(); }
      // The shell resets its bridge state when it switches modes without reloading this page:
      // report back so it knows the page is still connected (and where it is).
      post('target:viewport');
      return;
    }
    if (type === 'anchor:focus') {
      focusAnchor(typeof payload.id === 'string' ? payload.id.slice(0, 64) : null);
      return;
    }
    if (type === 'suggest:preview') {
      if (typeof payload.selector === 'string' && typeof payload.text === 'string') previewText(payload.selector.slice(0, 1024), payload.text);
      return;
    }
    if (type === 'suggest:clear') {
      clearPreviews();
      return;
    }
    if (type === 'draft:set') {
      draft = payload.draft && typeof payload.draft === 'object' ? toAnchor(payload.draft, DRAFT_ID) : null;
      if (draft) resolveElement(draft, true);
      sendFull = true;
      ensureLoop();
      // Report at once: a cleared draft must reach the shell even when no loop is left running.
      measure();
      return;
    }
    if (type === 'anchors:set') {
      const list = Array.isArray(payload.anchors) ? payload.anchors.slice(0, 500) : [];
      const previous = new Map(anchors.map((a) => [a.id, a]));
      anchors = list
        .filter((a) => a && typeof a.id === 'string')
        .map((a) => {
          const next = toAnchor(a, a.id.slice(0, 64));
          const old = previous.get(next.id);
          if (old && old.selector === next.selector && old.el && old.el.isConnected) next.el = old.el;
          else resolveElement(next, true);
          return next;
        });
      lastSent = new Map();
      sendFull = true;
      if (focusPending && focusId) {
        focusAnchor(focusId);
        return;
      }
      ensureLoop();
      // Report at once (not next frame), so newly listed pins appear without a frame's delay.
      measure();
    }
  });

  post('target:ready');
  document.addEventListener('DOMContentLoaded', () => post('target:ready'), { once: true });
  window.addEventListener('load', () => post('target:ready'), { once: true });
  window.addEventListener('resize', () => post('target:viewport'));
})();
</script>
HTML;
    }
}
