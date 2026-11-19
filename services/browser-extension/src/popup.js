const $ = (id) => document.getElementById(id);
let activeTab = null;
let canvases = [];
let selected = null;

function send(type, payload = {}) {
  return chrome.runtime.sendMessage({ type, ...payload }).then((response) => {
    if (!response?.ok) throw new Error(response?.error || 'Something went wrong.');
    return response.data;
  });
}

function say(text, ok = false) {
  $('message').textContent = text || '';
  $('message').className = ok ? 'ok' : '';
}

function originOf(url) {
  try {
    const parsed = new URL(url);
    return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.origin : null;
  } catch {
    return null;
  }
}

async function render() {
  const status = await send('status');
  $('connect').hidden = status.connected;
  $('review').hidden = !status.connected;
  $('who').textContent = status.connected ? status.userName || '' : '';
  if (!status.connected) {
    $('app-url').value = status.appUrl || $('app-url').value || '';
    return;
  }

  [activeTab] = await chrome.tabs.query({ active: true, currentWindow: true });
  const origin = originOf(activeTab?.url);
  $('open-app').href = `${status.appUrl}/dashboard`;
  if (!origin) {
    $('page').textContent = 'Open a website in this tab to leave feedback on it.';
    $('start').disabled = true;
    return;
  }
  $('page').textContent = new URL(activeTab.url).host;

  try {
    ({ canvases } = await send('canvases', { url: activeTab.url }));
  } catch (error) {
    say(error.message);
    return;
  }

  const list = $('canvas-list');
  list.replaceChildren();
  $('no-canvas').hidden = canvases.length > 0;
  canvases.forEach((canvas, index) => {
    const label = document.createElement('label');
    label.className = 'canvas';
    const radio = document.createElement('input');
    radio.type = 'radio';
    radio.name = 'canvas';
    radio.value = canvas.id;
    radio.checked = index === 0;
    radio.addEventListener('change', () => {
      selected = canvas;
      $('start').disabled = !canvas.canComment;
    });
    const text = document.createElement('span');
    const title = document.createElement('span');
    title.textContent = canvas.title;
    const meta = document.createElement('small');
    meta.textContent = [canvas.workspace, canvas.project].filter(Boolean).join(' · ');
    text.append(title, meta);
    label.append(radio, text);
    list.append(label);
  });
  selected = canvases[0] ?? null;
  $('start').disabled = !selected?.canComment;
}

$('connect-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  say('');
  const origin = originOf($('app-url').value.trim());
  if (!origin) return say('Enter the CanvasCue address, for example https://canvascue.example.com.');
  // Host access to CanvasCue lets the extension call its API without the page being involved.
  const granted = await chrome.permissions.request({ origins: [`${origin}/*`] });
  if (!granted) return say('The extension needs access to your CanvasCue address to connect.');
  try {
    await send('connect', { appUrl: origin, code: $('code').value });
    $('code').value = '';
    say('Connected.', true);
    await render();
  } catch (error) {
    say(error.message);
  }
});

$('start').addEventListener('click', async () => {
  if (!selected || !activeTab) return;
  say('');
  const origin = originOf(activeTab.url);
  // Access to this site lets the overlay come back after the page navigates.
  const granted = await chrome.permissions.request({ origins: [`${origin}/*`] }).catch(() => false);
  if (!granted) return say('Allow access to this site to comment on it.');
  try {
    await send('start', { tabId: activeTab.id, canvas: selected });
    window.close();
  } catch (error) {
    say(error.message);
  }
});

$('disconnect').addEventListener('click', async () => {
  await send('disconnect');
  say('Disconnected.', true);
  await render();
});

render().catch((error) => say(error.message));
