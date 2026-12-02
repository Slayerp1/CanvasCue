import { createServer, Server } from 'node:http';
import { AddressInfo } from 'node:net';
import { chromium } from 'playwright';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { isBlockedAddress, requestAllowed, startEgressProxy } from './egress';

describe('isBlockedAddress', () => {
  it.each([
    '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.100.100.200', '100.64.0.1',
    '198.18.0.1', '192.0.0.1', '224.0.0.1', '0.0.0.0', '::1', '::', 'fe80::1', 'fd00::1', 'ff02::1', '2001:db8::1',
    '::ffff:127.0.0.1', '::ffff:7f00:1', '::ffff:169.254.169.254', '::127.0.0.1', '64:ff9b::a9fe:a9fe', '2002:7f00:1::',
  ])('blocks %s', (ip) => expect(isBlockedAddress(ip)).toBe(true));

  it.each(['8.8.8.8', '93.184.216.34', '2606:4700:4700::1111', '::ffff:8.8.8.8', '2002:808:808::1'])('allows %s', (ip) =>
    expect(isBlockedAddress(ip)).toBe(false),
  );
});

describe('requestAllowed', () => {
  const resolve = async (host: string) => ({ 'public.test': ['93.184.216.34'], 'internal.test': ['169.254.169.254'], 'mixed.test': ['93.184.216.34', '10.0.0.1'] })[host] ?? [];

  it('allows public hosts and non-network schemes', async () => {
    expect(await requestAllowed('https://public.test/page', resolve)).toBe(true);
    expect(await requestAllowed('data:image/png;base64,AAAA', resolve)).toBe(true);
    expect(await requestAllowed('about:blank', resolve)).toBe(true);
  });

  it('refuses internal, mixed, unresolvable, literal internal and non-http requests', async () => {
    for (const url of [
      'http://internal.test/latest/meta-data/', 'http://mixed.test/', 'http://nowhere.test/', 'http://169.254.169.254/',
      'http://[::ffff:127.0.0.1]/', 'file:///etc/passwd', 'ftp://public.test/', 'http://user:pass@public.test/',
    ]) {
      expect(await requestAllowed(url, resolve), url).toBe(false);
    }
  });
});

describe('egress proxy in a real browser', () => {
  let server: Server;
  let port = 0;
  const hits: string[] = [];

  beforeAll(async () => {
    server = createServer((request, response) => {
      hits.push(`${request.headers.host?.split(':')[0]}${request.url}`);
      if (request.url === '/start') {
        response.writeHead(302, { Location: 'http://169.254.169.254/latest/meta-data/' });
        return response.end();
      }
      response.writeHead(200, { 'Content-Type': 'text/html' });
      if (request.url === '/embeds') {
        return response.end('<h1>page</h1><iframe src="http://10.0.0.1/admin"></iframe><img src="http://[::ffff:127.0.0.1]/secret">'
          + '<iframe src="https://169.254.169.254/latest/"></iframe><img src="http://internal.test/x.png">');
      }
      response.end('<h1>public page</h1>');
    });
    await new Promise<void>((done) => server.listen(0, '127.0.0.1', done));
    port = (server.address() as AddressInfo).port;
  });

  afterAll(() => new Promise<void>((done) => server.close(() => done())));

  it('lets public pages load but blocks redirects, frames, images and tunnels to internal addresses', async () => {
    const refused: string[] = [];
    // The test server stands in for a public site: "public.test" resolves to it and only its exact
    // address is treated as public. Everything else uses the real rules.
    const proxy = await startEgressProxy({
      resolve: async (host) => ({ 'public.test': ['127.0.0.1'], 'internal.test': ['169.254.169.254'] })[host] ?? [],
      isBlocked: (ip) => (ip === '127.0.0.1' ? false : isBlockedAddress(ip)),
      onBlocked: (host) => refused.push(host),
    });
    const browser = await chromium.launch({ args: proxy.args });
    try {
      const page = await browser.newPage();

      const ok = await page.goto(`http://public.test:${port}/plain`);
      expect(ok?.status()).toBe(200);
      expect(await page.textContent('h1')).toBe('public page');

      const redirected = await page.goto(`http://public.test:${port}/start`);
      expect(redirected?.status()).toBe(403);
      expect(await page.textContent('body')).toContain('Blocked by the CanvasCue renderer');

      await page.goto(`http://public.test:${port}/embeds`);
      await page.waitForTimeout(500);

      // Chromium writes the IPv4-mapped address as [::ffff:7f00:1]; the second 169.254.169.254 is the HTTPS tunnel.
      expect(refused).toEqual(expect.arrayContaining(['169.254.169.254', '10.0.0.1', '[::ffff:7f00:1]', 'internal.test']));
      expect(refused.filter((host) => host === '169.254.169.254')).toHaveLength(2);
      expect(hits.every((hit) => hit.startsWith('public.test'))).toBe(true);
    } finally {
      await browser.close();
      await proxy.close();
    }
  }, 30_000);
});
