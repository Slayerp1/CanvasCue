/*
 * CanvasCue overlay for the page the reviewer is on. Everything lives in a closed shadow root so the
 * page's CSS and scripts cannot restyle or read it. All page-supplied and server text goes in via
 * textContent; nothing is parsed as HTML.
 */
(function () {
  'use strict';

  if (globalThis.__canvascueOverlay) {
    globalThis.__canvascueOverlay.refresh();
    return;
  }

  const A = globalThis.CanvasCueAnchor;
  const STATUS_COLORS = { open: '#2563ff', in_progress: '#f59e0b', in_review: '#a855f7', resolved: '#10b981' };

  const state = { canvas: null, appUrl: null, threads: [], mode: 'browse', draft: null, openThreadId: null, frame: 0 };

  function send(type, payload = {}) {
    return chrome.runtime.sendMessage({ type, ...payload }).then((response) => {
      if (!response?.ok) throw new Error(response?.error || 'Something went wrong.');
      return response.data;
    });
  }

  // ---- DOM ---------------------------------------------------------------------------------------
  const host = document.createElement('canvascue-overlay');
  host.style.cssText = 'all: initial; position: fixed; inset: 0; z-index: 2147483647; pointer-events: none;';
  const root = host.attachShadow({ mode: 'closed' });

  const style = document.createElement('style');
  style.textContent = `
    :host { all: initial; }
    * { box-sizing: border-box; font: 13px/1.4 system-ui, -apple-system, 'Segoe UI', sans-serif; }
    .catcher { position: fixed; inset: 0; cursor: crosshair; pointer-events: auto; background: rgba(37, 99, 255, 0.04); }
    .toolbar { position: fixed; left: 50%; bottom: 16px; transform: translateX(-50%); display: flex; align-items: center; gap: 8px;
      padding: 6px 8px 6px 12px; border-radius: 999px; background: #1f1f1f; color: #fff; box-shadow: 0 8px 30px rgba(0,0,0,.25); pointer-events: auto; }
    .toolbar .title { max-width: 220px; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; color: #d6d3d1; }
    button { font: inherit; cursor: pointer; border: 0; border-radius: 999px; padding: 6px 12px; }
    button:focus-visible, a:focus-visible, textarea:focus-visible { outline: 2px solid #93b4ff; outline-offset: 2px; }
    .mode { background: #2563ff; color: #fff; font-weight: 600; }
    .mode[aria-pressed="false"] { background: #3a3a3a; }
    .ghost { background: transparent; color: #d6d3d1; padding: 6px 8px; }
    .toolbar a { color: #d6d3d1; text-decoration: underline; }
    .pin { position: fixed; width: 28px; height: 28px; margin: -14px 0 0 -14px; border-radius: 50%; border: 2px solid #fff; color: #fff;
      font-weight: 700; font-size: 11px; display: flex; align-items: center; justify-content: center; padding: 0; pointer-events: auto;
      box-shadow: 0 2px 8px rgba(0,0,0,.3); }
    .pin[aria-expanded="true"] { box-shadow: 0 0 0 4px #fff, 0 2px 8px rgba(0,0,0,.3); }
    .card { position: fixed; width: 300px; padding: 12px; border-radius: 12px; background: #fff; color: #242424; pointer-events: auto;
      border: 1px solid #e7e5e2; box-shadow: 0 12px 40px rgba(0,0,0,.18); }
    .card p { margin: 0 0 8px; white-space: pre-wrap; word-break: break-word; }
    .card .meta { color: #6b6661; font-size: 12px; margin-bottom: 6px; }
    .card a { color: #2563ff; }
    textarea { width: 100%; min-height: 84px; resize: vertical; padding: 8px; border: 1px solid #c9c5c0; border-radius: 8px; color: #242424; background: #fff; }
    .row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; }
    .send { background: #2563ff; color: #fff; font-weight: 600; }
    .send:disabled { opacity: .5; cursor: not-allowed; }
    .cancel { background: #f3f2f0; color: #242424; }
    label.team { display: flex; gap: 6px; align-items: center; color: #6b6661; font-size: 12px; }
    .draft-dot { position: fixed; width: 18px; height: 18px; margin: -9px 0 0 -9px; border-radius: 50%; background: #2563ff; border: 3px solid #fff; box-shadow: 0 2px 8px rgba(0,0,0,.3); }
    .toast { position: fixed; left: 50%; bottom: 70px; transform: translateX(-50%); padding: 8px 12px; border-radius: 8px; background: #1f1f1f; color: #fff; }
    .error { color: #b42318; font-size: 12px; margin-top: 6px; }
  `;

  const layer = document.createElement('div');
  const catcher = document.createElement('div');
  catcher.className = 'catcher';
  catcher.hidden = true;
  const toolbar = document.createElement('div');
  toolbar.className = 'toolbar';
  toolbar.setAttribute('role', 'toolbar');
  toolbar.setAttribute('aria-label', 'CanvasCue');
  const title = document.createElement('span');
  title.className = 'title';
  const modeButton = document.createElement('button');
  modeButton.className = 'mode';
  modeButton.type = 'button';
  const count = document.createElement('span');
  count.className = 'title';
  const openLink = document.createElement('a');
  openLink.target = '_blank';
  openLink.rel = 'noreferrer';
  openLink.textContent = 'Open in CanvasCue';
  const close = document.createElement('button');
  close.className = 'ghost';
  close.type = 'button';
  close.setAttribute('aria-label', 'Stop reviewing this page');
  close.textContent = '✕';
  toolbar.append(title, modeButton, count, openLink, close);

  const live = document.createElement('div');
  live.setAttribute('role', 'status');
  live.setAttribute('aria-live', 'polite');
  live.style.cssText = 'position:fixed;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);';

  root.append(style, catcher, layer, toolbar, live);
  document.documentElement.append(host);

  // ---- Anchoring ---------------------------------------------------------------------------------
  function selectorFor(element) {
    if (!(element instanceof Element)) return null;
    if (element.id && document.querySelectorAll(`#${CSS.escape(element.id)}`).length === 1) return `#${CSS.escape(element.id)}`;
    const parts = [];
    let node = element;
    while (node && node.nodeType === 1 && node !== document.documentElement && parts.length < 8) {
      if (node.id && document.querySelectorAll(`#${CSS.escape(node.id)}`).length === 1) {
        parts.unshift(`#${CSS.escape(node.id)}`);
        break;
      }
      const tag = node.localName;
      let index = 1;
      let sibling = node;
      while ((sibling = sibling.previousElementSibling)) if (sibling.localName === tag) index++;
      parts.unshift(`${CSS.escape(tag)}:nth-of-type(${index})`);
      node = node.parentElement;
    }
    return parts.join(' > ') || null;
  }

  function resolveRect(selector) {
    try {
      const element = document.querySelector(selector);
      return element ? element.getBoundingClientRect() : null;
    } catch {
      return null;
    }
  }

  function elementAt(x, y) {
    catcher.hidden = true;
    host.style.display = 'none';
    const element = document.elementFromPoint(x, y);
    host.style.display = '';
    catcher.hidden = state.mode !== 'comment';
    return element;
  }

  // ---- Rendering ---------------------------------------------------------------------------------
  function threadsOnPage() {
    const path = A.pagePath(location.href);
    return state.threads.filter((thread) => A.isThreadOnPage(thread.anchor?.route?.path ?? null, path));
  }

  function render() {
    const viewport = { width: innerWidth, height: innerHeight };
    const scroll = { x: scrollX, y: scrollY };
    const visible = threadsOnPage();
    layer.replaceChildren();

    title.textContent = state.canvas ? `CanvasCue · ${state.canvas.title}` : 'CanvasCue';
    modeButton.textContent = state.mode === 'comment' ? 'Commenting' : 'Comment';
    modeButton.setAttribute('aria-pressed', String(state.mode === 'comment'));
    modeButton.hidden = !state.canvas?.canComment;
    count.textContent = `${visible.length} on this page`;
    const link = state.canvas ? A.threadLink(state.appUrl, state.canvas.reviewUrl, null) : null;
    openLink.hidden = !link;
    if (link) openLink.href = link;
    catcher.hidden = state.mode !== 'comment';

    for (const thread of visible) {
      const point = A.pinPoint(thread.anchor, { resolveRect, scroll, viewport });
      if (!point || point.x < -20 || point.y < -20 || point.x > viewport.width + 20 || point.y > viewport.height + 20) continue;
      const pin = document.createElement('button');
      pin.type = 'button';
      pin.className = 'pin';
      pin.textContent = thread.number ?? '•';
      pin.style.left = `${point.x}px`;
      pin.style.top = `${point.y}px`;
      pin.style.background = STATUS_COLORS[thread.status] || STATUS_COLORS.open;
      pin.setAttribute('aria-label', `Comment ${thread.number ?? ''}`.trim());
      pin.setAttribute('aria-expanded', String(state.openThreadId === thread.id));
      pin.addEventListener('click', (event) => {
        event.stopPropagation();
        state.openThreadId = state.openThreadId === thread.id ? null : thread.id;
        state.draft = null;
        render();
      });
      layer.append(pin);
      if (state.openThreadId === thread.id) layer.append(threadCard(thread, point));
    }

    if (state.draft) {
      const dot = document.createElement('span');
      dot.className = 'draft-dot';
      dot.style.left = `${state.draft.clientX}px`;
      dot.style.top = `${state.draft.clientY}px`;
      layer.append(dot, composer(state.draft));
    }
  }

  function place(card, point) {
    card.style.left = `${Math.min(Math.max(8, point.x + 18), innerWidth - 310)}px`;
    card.style.top = `${Math.min(Math.max(8, point.y - 10), innerHeight - 220)}px`;
  }

  function threadCard(thread, point) {
    const card = document.createElement('div');
    card.className = 'card';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-label', `Comment ${thread.number ?? ''}`.trim());
    const meta = document.createElement('div');
    meta.className = 'meta';
    meta.textContent = [thread.creator?.name, (thread.status || '').replace('_', ' ')].filter(Boolean).join(' · ');
    const body = document.createElement('p');
    body.textContent = thread.firstComment?.body || thread.title || '';
    card.append(meta, body);
    const link = A.threadLink(state.appUrl, state.canvas?.reviewUrl, thread.id);
    if (link) {
      const a = document.createElement('a');
      a.href = link;
      a.target = '_blank';
      a.rel = 'noreferrer';
      a.textContent = thread.replyCount ? `Open thread (${thread.replyCount} replies)` : 'Open thread to reply';
      card.append(a);
    }
    place(card, point);
    return card;
  }

  function composer(draft) {
    const card = document.createElement('form');
    card.className = 'card';
    card.setAttribute('aria-label', 'New comment');
    const label = document.createElement('label');
    label.textContent = 'Comment';
    label.style.cssText = 'display:block;font-weight:600;margin-bottom:4px;';
    const textarea = document.createElement('textarea');
    textarea.id = 'canvascue-comment';
    label.htmlFor = textarea.id;
    textarea.placeholder = 'What should change here?';
    textarea.value = draft.body || '';
    textarea.addEventListener('input', () => {
      draft.body = textarea.value;
      sendButton.disabled = !textarea.value.trim();
    });
    const row = document.createElement('div');
    row.className = 'row';
    const team = document.createElement('label');
    team.className = 'team';
    const teamBox = document.createElement('input');
    teamBox.type = 'checkbox';
    teamBox.checked = draft.visibility === 'team';
    teamBox.addEventListener('change', () => (draft.visibility = teamBox.checked ? 'team' : 'public'));
    team.append(teamBox, document.createTextNode('Team only'));
    const buttons = document.createElement('span');
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'cancel';
    cancel.textContent = 'Cancel';
    cancel.addEventListener('click', () => {
      state.draft = null;
      render();
    });
    const sendButton = document.createElement('button');
    sendButton.type = 'submit';
    sendButton.className = 'send';
    sendButton.textContent = draft.sending ? 'Sending…' : 'Send';
    sendButton.disabled = draft.sending || !textarea.value.trim();
    buttons.append(cancel, document.createTextNode(' '), sendButton);
    row.append(team, buttons);
    card.append(label, textarea, row);
    if (draft.error) {
      const error = document.createElement('p');
      error.className = 'error';
      error.setAttribute('role', 'alert');
      error.textContent = draft.error;
      card.append(error);
    }
    card.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (draft.sending || !textarea.value.trim()) return;
      draft.sending = true;
      draft.error = null;
      render();
      try {
        const { thread } = await send('createThread', { body: textarea.value.trim(), anchor: draft.anchor, visibility: draft.visibility });
        state.threads = [thread, ...state.threads.filter((t) => t.id !== thread.id)];
        state.draft = null;
        state.mode = 'browse';
        announce(`Comment ${thread.number ?? ''} posted.`.replace('  ', ' '));
      } catch (error) {
        draft.sending = false;
        draft.error = error.message;
      }
      render();
    });
    card.addEventListener('click', (event) => event.stopPropagation());
    place(card, { x: draft.clientX, y: draft.clientY });
    queueMicrotask(() => textarea.focus());
    return card;
  }

  function announce(text) {
    live.textContent = text;
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.textContent = text;
    root.append(toast);
    setTimeout(() => toast.remove(), 2500);
  }

  // ---- Events ------------------------------------------------------------------------------------
  catcher.addEventListener('click', (event) => {
    if (state.mode !== 'comment') return;
    const element = elementAt(event.clientX, event.clientY);
    const selector = selectorFor(element);
    const anchor = A.buildAnchor({
      clientX: event.clientX,
      clientY: event.clientY,
      viewport: { width: innerWidth, height: innerHeight },
      scroll: { x: scrollX, y: scrollY },
      selector,
      rect: element ? element.getBoundingClientRect() : null,
      title: document.title,
      path: A.pagePath(location.href),
      client: A.describeClient(navigator.userAgent, innerWidth),
    });
    state.openThreadId = null;
    state.draft = { anchor, clientX: event.clientX, clientY: event.clientY, body: '', visibility: 'public' };
    render();
  });

  // Let the page scroll underneath while commenting.
  catcher.addEventListener('wheel', (event) => scrollBy(event.deltaX, event.deltaY), { passive: true });

  modeButton.addEventListener('click', () => {
    state.mode = state.mode === 'comment' ? 'browse' : 'comment';
    state.draft = null;
    render();
  });

  close.addEventListener('click', () => {
    send('stop').catch(() => {});
    teardown();
  });

  function onKey(event) {
    if (event.key !== 'Escape') return;
    if (state.draft) state.draft = null;
    else if (state.openThreadId) state.openThreadId = null;
    else if (state.mode === 'comment') state.mode = 'browse';
    else return;
    render();
  }

  function schedule() {
    if (state.frame) return;
    state.frame = requestAnimationFrame(() => {
      state.frame = 0;
      if (!state.draft) render();
    });
  }

  const observer = new MutationObserver((records) => {
    if (records.every((record) => host.contains(record.target) || record.target === host)) return;
    schedule();
  });

  // Single-page apps change the URL without a page load.
  let lastPath = A.pagePath(location.href);
  const pathTimer = setInterval(() => {
    const path = A.pagePath(location.href);
    if (path !== lastPath) {
      lastPath = path;
      state.draft = null;
      state.openThreadId = null;
      render();
    }
  }, 500);

  addEventListener('scroll', schedule, { passive: true, capture: true });
  addEventListener('resize', schedule, { passive: true });
  addEventListener('keydown', onKey, true);
  observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });

  function teardown() {
    removeEventListener('scroll', schedule, { capture: true });
    removeEventListener('resize', schedule);
    removeEventListener('keydown', onKey, true);
    observer.disconnect();
    clearInterval(pathTimer);
    host.remove();
    delete globalThis.__canvascueOverlay;
  }

  async function refresh() {
    try {
      const session = await send('session');
      if (!session.canvas) return teardown();
      state.canvas = session.canvas;
      state.appUrl = session.appUrl;
      const { threads } = await send('threads');
      state.threads = Array.isArray(threads) ? threads : [];
    } catch (error) {
      announce(error.message);
    }
    render();
  }

  globalThis.__canvascueOverlay = { refresh };
  render();
  refresh();
})();
