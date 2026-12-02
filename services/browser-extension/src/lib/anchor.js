/*
 * Pure helpers shared by the content script, popup and tests. No DOM access here.
 * Loaded as a classic script in the page (exposes globalThis.CanvasCueAnchor) and via require() in tests.
 */
(function (root) {
  'use strict';

  function originOf(url) {
    try {
      const parsed = new URL(url);
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
      return parsed.origin;
    } catch {
      return null;
    }
  }

  /** Path used to group comments by page. Query strings are left out on purpose (they can hold secrets). */
  function pagePath(url) {
    try {
      const parsed = new URL(url);
      return parsed.pathname || '/';
    } catch {
      return '/';
    }
  }

  function stripPath(path) {
    return (String(path).split('#')[0].split('?')[0].replace(/\/+$/, '') || '/');
  }

  function isThreadOnPage(threadPath, currentPath) {
    if (!threadPath || !currentPath) return true;
    return stripPath(threadPath) === stripPath(currentPath);
  }

  function clamp01(value) {
    return Math.min(1, Math.max(0, Number.isFinite(value) ? value : 0));
  }

  function round4(value) {
    return Math.round(value * 10000) / 10000;
  }

  /**
   * Anchor v2 payload for a click at (clientX, clientY). `rect` is the clicked element's client rect.
   * No element text is sent: pages behind a login often show private data.
   */
  function buildAnchor({ clientX, clientY, viewport, scroll, selector, rect, title, path, client }) {
    const width = Math.max(1, Math.round(viewport.width));
    const height = Math.max(1, Math.round(viewport.height));
    const scrollX = Math.max(0, Math.round(scroll.x));
    const scrollY = Math.max(0, Math.round(scroll.y));
    const anchor = {
      normalized: { x: round4(clamp01(clientX / width)), y: round4(clamp01(clientY / height)) },
      viewport: { width: Math.min(10000, width), height: Math.min(10000, height) },
      route: { path: String(path || '/').slice(0, 2048), title: title ? String(title).slice(0, 255) : null },
      scroll: { x: scrollX, y: scrollY },
      client: client || null,
    };

    if (selector && rect && rect.width > 0 && rect.height > 0) {
      anchor.selection = {
        selector: String(selector).slice(0, 1024),
        offset: {
          x: round4(clamp01((clientX - rect.left) / rect.width)),
          y: round4(clamp01((clientY - rect.top) / rect.height)),
        },
        document: { x: Math.round(clientX + scrollX), y: Math.round(clientY + scrollY) },
        text: null,
      };
    }

    return anchor;
  }

  /**
   * Where a thread's pin belongs in viewport coordinates, or null when it can't be placed.
   * Order: live element (selector + offset), stored document point, then the normalized click point.
   */
  function pinPoint(anchor, { resolveRect, scroll, viewport }) {
    if (!anchor) return null;
    const element = anchor.element;
    if (element && element.selector && typeof resolveRect === 'function') {
      const rect = resolveRect(element.selector);
      if (rect && rect.width > 0 && rect.height > 0) {
        const offset = element.offset || { x: 0.5, y: 0.5 };
        return { x: rect.left + rect.width * offset.x, y: rect.top + rect.height * offset.y, strategy: 'element' };
      }
    }
    if (anchor.document && Number.isFinite(anchor.document.x) && Number.isFinite(anchor.document.y)) {
      return { x: anchor.document.x - scroll.x, y: anchor.document.y - scroll.y, strategy: 'document' };
    }
    if (anchor.normalized && anchor.viewport) {
      const saved = anchor.scroll || { x: 0, y: 0 };
      return {
        x: anchor.normalized.x * viewport.width - (scroll.x - (saved.x || 0)),
        y: anchor.normalized.y * anchor.viewport.height - (scroll.y - (saved.y || 0)),
        strategy: 'normalized',
      };
    }
    return null;
  }

  function describeClient(userAgent, width) {
    const ua = String(userAgent || '');
    const match = (pattern) => (ua.match(pattern) || [])[1] || null;
    const browser = /Edg\//.test(ua)
      ? `Edge ${match(/Edg\/(\d+)/) || ''}`
      : /Chrome\//.test(ua)
        ? `Chrome ${match(/Chrome\/(\d+)/) || ''}`
        : /Firefox\//.test(ua)
          ? `Firefox ${match(/Firefox\/(\d+)/) || ''}`
          : null;
    const os = /Windows NT/.test(ua) ? 'Windows' : /Mac OS X/.test(ua) ? 'macOS' : /Android/.test(ua) ? 'Android' : /CrOS/.test(ua) ? 'ChromeOS' : /Linux/.test(ua) ? 'Linux' : null;
    const device = width < 600 ? 'mobile' : width < 1024 ? 'tablet' : 'desktop';
    return { browser: browser ? browser.trim() : null, os, device };
  }

  /** Link to a thread in CanvasCue, only if it points at the connected CanvasCue origin. */
  function threadLink(appUrl, reviewUrl, threadId) {
    const appOrigin = originOf(appUrl);
    if (!appOrigin || originOf(reviewUrl) !== appOrigin) return null;
    const url = new URL(reviewUrl);
    if (threadId) url.searchParams.set('thread', threadId);
    return url.toString();
  }

  const STATUS_LABELS = { open: 'Active', in_progress: 'In progress', in_review: 'In review', resolved: 'Resolved' };

  /** Statuses a thread may move to next (mirrors CanvasCue's review page). */
  function nextStatuses(status) {
    return { open: ['in_progress', 'resolved'], in_progress: ['in_review', 'resolved'], in_review: ['resolved'], resolved: ['open'] }[status] || [];
  }

  const api = { originOf, pagePath, isThreadOnPage, buildAnchor, pinPoint, describeClient, threadLink, nextStatuses, STATUS_LABELS, clamp01, round4 };

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  } else {
    root.CanvasCueAnchor = api;
  }
})(typeof globalThis !== 'undefined' ? globalThis : this);
