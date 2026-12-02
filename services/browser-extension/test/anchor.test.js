const test = require('node:test');
const assert = require('node:assert/strict');
const A = require('../src/lib/anchor.js');

test('originOf accepts only http(s)', () => {
  assert.equal(A.originOf('https://app.example.com/a?b=1'), 'https://app.example.com');
  assert.equal(A.originOf('http://localhost:8787/x'), 'http://localhost:8787');
  assert.equal(A.originOf('javascript:alert(1)'), null);
  assert.equal(A.originOf('chrome://extensions'), null);
  assert.equal(A.originOf('not a url'), null);
});

test('pagePath drops query strings and fragments', () => {
  assert.equal(A.pagePath('https://x.test/account/billing?token=secret#top'), '/account/billing');
  assert.equal(A.isThreadOnPage('/account/billing/', '/account/billing'), true);
  assert.equal(A.isThreadOnPage('/a', '/b'), false);
  assert.equal(A.isThreadOnPage(null, '/b'), true);
});

test('buildAnchor records the click point, element offset and document point, but no text', () => {
  const anchor = A.buildAnchor({
    clientX: 300, clientY: 200,
    viewport: { width: 1200, height: 800 },
    scroll: { x: 0, y: 500 },
    selector: 'main > h1',
    rect: { left: 200, top: 150, width: 400, height: 100 },
    title: 'Billing', path: '/account/billing',
    client: { browser: 'Chrome 149', os: 'macOS', device: 'desktop' },
  });
  assert.deepEqual(anchor.normalized, { x: 0.25, y: 0.25 });
  assert.deepEqual(anchor.scroll, { x: 0, y: 500 });
  assert.deepEqual(anchor.selection.offset, { x: 0.25, y: 0.5 });
  assert.deepEqual(anchor.selection.document, { x: 300, y: 700 });
  assert.equal(anchor.selection.text, null);
});

test('buildAnchor without an element still yields a valid anchor', () => {
  const anchor = A.buildAnchor({ clientX: 5000, clientY: -3, viewport: { width: 1000, height: 500 }, scroll: { x: 0, y: 0 }, path: '/' });
  assert.deepEqual(anchor.normalized, { x: 1, y: 0 });
  assert.equal(anchor.selection, undefined);
});

test('pinPoint prefers the live element, then the document point, then the normalized point', () => {
  const thread = {
    element: { selector: '#total', offset: { x: 0.5, y: 0.5 } },
    document: { x: 640, y: 900 },
    normalized: { x: 0.5, y: 0.5 }, viewport: { width: 1280, height: 800 }, scroll: { x: 0, y: 500 },
  };
  const ctx = { scroll: { x: 0, y: 600 }, viewport: { width: 1280, height: 800 } };
  assert.deepEqual(A.pinPoint(thread, { ...ctx, resolveRect: () => ({ left: 100, top: 100, width: 200, height: 40 }) }), { x: 200, y: 120, strategy: 'element' });
  assert.deepEqual(A.pinPoint(thread, { ...ctx, resolveRect: () => null }), { x: 640, y: 300, strategy: 'document' });
  const legacy = { normalized: { x: 0.5, y: 0.5 }, viewport: { width: 1280, height: 800 }, scroll: { x: 0, y: 500 } };
  assert.deepEqual(A.pinPoint(legacy, { ...ctx, resolveRect: () => null }), { x: 640, y: 300, strategy: 'normalized' });
});

test('threadLink only links back to the connected CanvasCue origin', () => {
  assert.equal(A.threadLink('http://localhost:8000', 'http://localhost:8000/canvases/ABC/review', 'T1'), 'http://localhost:8000/canvases/ABC/review?thread=T1');
  assert.equal(A.threadLink('http://localhost:8000', 'https://evil.test/canvases/ABC/review', 'T1'), null);
});

test('describeClient summarises the browser without the full user agent', () => {
  const ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36';
  assert.deepEqual(A.describeClient(ua, 1440), { browser: 'Chrome 149', os: 'macOS', device: 'desktop' });
});

test('nextStatuses mirrors the review page transitions', () => {
  assert.deepEqual(A.nextStatuses('open'), ['in_progress', 'resolved']);
  assert.deepEqual(A.nextStatuses('in_progress'), ['in_review', 'resolved']);
  assert.deepEqual(A.nextStatuses('in_review'), ['resolved']);
  assert.deepEqual(A.nextStatuses('resolved'), ['open']);
  assert.deepEqual(A.nextStatuses('weird'), []);
});
