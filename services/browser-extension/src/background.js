/*
 * CanvasCue extension service worker. It is the only place that holds the connection code and talks to
 * the CanvasCue API. Content scripts and the popup ask it to do a fixed set of things via messages.
 */
const API_PREFIX = '/api/v1/extension';
const SESSION_PREFIX = 'tab:';

async function settings() {
  const { appUrl = null, token = null, userName = null } = await chrome.storage.local.get(['appUrl', 'token', 'userName']);
  return { appUrl, token, userName };
}

function originOf(url) {
  try {
    const parsed = new URL(url);
    return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.origin : null;
  } catch {
    return null;
  }
}

async function api(path, { method = 'GET', body, appUrl, token } = {}) {
  const current = appUrl && token ? { appUrl, token } : await settings();
  if (!current.appUrl || !current.token) throw Object.assign(new Error('Connect the extension to CanvasCue first.'), { status: 401 });

  const response = await fetch(current.appUrl + API_PREFIX + path, {
    method,
    credentials: 'omit',
    headers: {
      Authorization: `Bearer ${current.token}`,
      Accept: 'application/json',
      ...(body ? { 'Content-Type': 'application/json' } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw Object.assign(new Error(firstError || data.message || `CanvasCue returned ${response.status}.`), { status: response.status });
  }
  return data;
}

async function tabSession(tabId) {
  const key = SESSION_PREFIX + tabId;
  return (await chrome.storage.session.get(key))[key] ?? null;
}

// The overlay may only reply to or change threads that belong to the canvas its tab was started with.
async function rememberThreads(tabId, threads, append = false) {
  const key = `threads:${tabId}`;
  const ids = (Array.isArray(threads) ? threads : []).map((thread) => thread?.id).filter(Boolean);
  const existing = append ? (await chrome.storage.session.get(key))[key] ?? [] : [];
  await chrome.storage.session.set({ [key]: [...new Set([...existing, ...ids])] });
}

async function assertTabThread(sender, threadId) {
  if (!sender.tab || !(await tabSession(sender.tab.id))) throw new Error('No canvas for this tab.');
  const key = `threads:${sender.tab.id}`;
  const ids = (await chrome.storage.session.get(key))[key] ?? [];
  if (!ids.includes(threadId)) throw new Error('That comment is not on this canvas.');
}

async function inject(tabId) {
  await chrome.scripting.executeScript({ target: { tabId }, files: ['src/lib/anchor.js', 'src/content.js'] });
}

// Only the extension's own popup page has this URL; content scripts report the web page's URL instead.
const fromPopup = (sender) => Boolean(sender.url?.startsWith(chrome.runtime.getURL('src/popup.html')));

const handlers = {
  async status() {
    const { appUrl, token, userName } = await settings();
    return { connected: Boolean(appUrl && token), appUrl, userName };
  },

  async connect({ appUrl, code }, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    const origin = originOf(appUrl);
    if (!origin) throw new Error('Enter the CanvasCue address, for example https://canvascue.example.com.');
    const token = String(code || '').trim();
    if (!/^\d+\|[A-Za-z0-9]{20,}$/.test(token)) throw new Error('That connection code does not look right. Create a new one in CanvasCue.');
    const session = await api('/session', { appUrl: origin, token });
    await chrome.storage.local.set({ appUrl: origin, token, userName: session.user?.name ?? null });
    return { connected: true, appUrl: origin, userName: session.user?.name ?? null };
  },

  async disconnect(_message, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    await chrome.storage.local.remove(['appUrl', 'token', 'userName']);
    await chrome.storage.session.clear();
    return { connected: false };
  },

  async canvases({ url }, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    if (!originOf(url)) return { canvases: [] };
    return api(`/canvases?url=${encodeURIComponent(url)}`);
  },

  async workspaces(_message, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    return api('/session');
  },

  async createCanvas({ url, title, workspace }, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    if (!originOf(url)) throw new Error('Only http and https pages can become canvases.');
    return api('/canvases', { method: 'POST', body: { url, title: title ? String(title).slice(0, 160) : null, workspace } });
  },

  async start({ tabId, canvas }, sender) {
    if (!fromPopup(sender)) throw new Error('Not allowed.');
    if (!Number.isInteger(tabId) || !canvas?.id) throw new Error('Pick a canvas first.');
    const tab = await chrome.tabs.get(tabId);
    const siteOrigin = originOf(tab.url);
    if (!siteOrigin || siteOrigin !== originOf(canvas.url)) throw new Error('This tab is not on the canvas website.');
    await chrome.storage.session.set({
      [SESSION_PREFIX + tabId]: { id: canvas.id, title: canvas.title, url: canvas.url, reviewUrl: canvas.reviewUrl, canComment: canvas.canComment !== false },
    });
    await inject(tabId);
    return { started: true };
  },

  // Content-script requests act only on the canvas this tab was started with.
  async session(_message, sender) {
    if (!sender.tab) throw new Error('Not allowed.');
    const canvas = await tabSession(sender.tab.id);
    const { appUrl } = await settings();
    return { canvas, appUrl };
  },

  async threads(_message, sender) {
    const canvas = sender.tab ? await tabSession(sender.tab.id) : null;
    if (!canvas) throw new Error('No canvas for this tab.');
    const data = await api(`/canvases/${encodeURIComponent(canvas.id)}/threads`);
    await rememberThreads(sender.tab.id, data.threads);
    return data;
  },

  async reply({ threadId, body, visibility }, sender) {
    await assertTabThread(sender, threadId);
    return api(`/threads/${encodeURIComponent(threadId)}/replies`, {
      method: 'POST',
      body: { body: String(body || '').slice(0, 10000), visibility: visibility === 'team' ? 'team' : 'public' },
    });
  },

  async setStatus({ threadId, status }, sender) {
    await assertTabThread(sender, threadId);
    return api(`/threads/${encodeURIComponent(threadId)}/status`, { method: 'PATCH', body: { status: String(status) } });
  },

  async createThread({ body, anchor, visibility }, sender) {
    const canvas = sender.tab ? await tabSession(sender.tab.id) : null;
    if (!canvas) throw new Error('No canvas for this tab.');
    const data = await api(`/canvases/${encodeURIComponent(canvas.id)}/threads`, {
      method: 'POST',
      body: { body: String(body || '').slice(0, 10000), anchor, visibility: visibility === 'team' ? 'team' : 'public' },
    });
    await rememberThreads(sender.tab.id, [data.thread], true);
    return data;
  },

  async stop(_message, sender) {
    if (sender.tab) await chrome.storage.session.remove([SESSION_PREFIX + sender.tab.id, `threads:${sender.tab.id}`]);
    return { stopped: true };
  },
};

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  if (sender.id !== chrome.runtime.id || !message || !Object.hasOwn(handlers, message.type)) return false;
  handlers[message.type](message, sender).then(
    (data) => sendResponse({ ok: true, data }),
    (error) => sendResponse({ ok: false, error: error.message, status: error.status ?? null }),
  );
  return true;
});

// Keep reviewing after the page navigates (full page loads drop the overlay), but only on the canvas's site.
chrome.tabs.onUpdated.addListener(async (tabId, change, tab) => {
  if (change.status !== 'complete') return;
  const canvas = await tabSession(tabId);
  if (!canvas) return;
  if (originOf(tab.url) !== originOf(canvas.url)) {
    await chrome.storage.session.remove(SESSION_PREFIX + tabId);
    return;
  }
  try {
    await inject(tabId);
  } catch {
    // No host permission for this site (or a restricted page): the reviewer can start again from the popup.
  }
});

chrome.tabs.onRemoved.addListener((tabId) => chrome.storage.session.remove([SESSION_PREFIX + tabId, `threads:${tabId}`]));
