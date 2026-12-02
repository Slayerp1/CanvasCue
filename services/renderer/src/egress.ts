import { lookup } from 'node:dns/promises';
import { createServer, IncomingMessage, request as httpRequest } from 'node:http';
import { AddressInfo, connect, isIP } from 'node:net';

/**
 * Egress check for every request the renderer's browser makes (page, redirects, frames, sub-resources).
 * The server validates the canvas URL when the job is queued, but Chromium then follows redirects and
 * loads frames and resources itself; without this, a page could make it load (and screenshot) cloud
 * metadata or internal services. Mirrors App\Domain\Canvases\Services\WebsiteUrlSafety's ranges.
 *
 * The renderer starts Chromium with this module's egress proxy as its only route out, so every
 * connection (page, each redirect hop, frames, images, scripts, HTTPS tunnels) is checked here, and the
 * proxy connects to the exact address it checked: Chromium never resolves DNS itself, so DNS rebinding
 * between the check and the connection is not possible.
 */

const BLOCKED_IPV4: Array<[string, number]> = [
  ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16],
  ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.88.99.0', 24], ['192.168.0.0', 16],
  ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
];

const BLOCKED_IPV6: Array<[string, number]> = [
  ['::', 128], ['::1', 128], ['100::', 64], ['2001::', 23], ['2001:db8::', 32], ['fc00::', 7],
  ['fe80::', 10], ['fec0::', 10], ['ff00::', 8],
];

function ipv4Bytes(ip: string): number[] {
  return ip.split('.').map((part) => Number(part));
}

function ipv6Bytes(ip: string): number[] {
  let address = ip.toLowerCase();
  // Trailing dotted IPv4 (::ffff:1.2.3.4) becomes two hex groups.
  const dotted = address.match(/(\d+\.\d+\.\d+\.\d+)$/);
  if (dotted) {
    const [a, b, c, d] = ipv4Bytes(dotted[1]);
    address = address.slice(0, -dotted[1].length) + `${((a << 8) | b).toString(16)}:${((c << 8) | d).toString(16)}`;
  }
  const [head, tail] = address.includes('::') ? address.split('::') : [address, undefined];
  const headGroups = head ? head.split(':') : [];
  const tailGroups = tail !== undefined && tail !== '' ? tail.split(':') : [];
  const missing = 8 - headGroups.length - tailGroups.length;
  const groups = [...headGroups, ...Array(tail !== undefined ? missing : 0).fill('0'), ...tailGroups];
  return groups.flatMap((group) => {
    const value = parseInt(group || '0', 16);
    return [(value >> 8) & 0xff, value & 0xff];
  });
}

function inRange(bytes: number[], network: number[], bits: number): boolean {
  for (let i = 0; i < bits; i++) {
    const byte = i >> 3;
    const mask = 0x80 >> (i & 7);
    if ((bytes[byte] & mask) !== (network[byte] & mask)) return false;
  }
  return true;
}

/** The IPv4 address inside IPv4-mapped, IPv4-compatible, NAT64 and 6to4 IPv6 addresses. */
function embeddedIpv4(bytes: number[]): string | null {
  const zeros10 = bytes.slice(0, 10).every((b) => b === 0);
  const tail = bytes.slice(12);
  if (zeros10 && bytes[10] === 0xff && bytes[11] === 0xff) return tail.join('.');
  if (zeros10 && bytes[10] === 0 && bytes[11] === 0 && tail.some((b, i) => (i < 3 ? b !== 0 : b > 1))) return tail.join('.');
  if (bytes[0] === 0x00 && bytes[1] === 0x64 && bytes[2] === 0xff && bytes[3] === 0x9b && bytes.slice(4, 12).every((b) => b === 0)) {
    return tail.join('.');
  }
  if (bytes[0] === 0x20 && bytes[1] === 0x02) return bytes.slice(2, 6).join('.');
  return null;
}

/** True for loopback, private, link-local, metadata, reserved and other non-public addresses. */
export function isBlockedAddress(ip: string): boolean {
  const family = isIP(ip);
  if (family === 4) return BLOCKED_IPV4.some(([network, bits]) => inRange(ipv4Bytes(ip), ipv4Bytes(network), bits));
  if (family === 6) {
    const bytes = ipv6Bytes(ip);
    const embedded = embeddedIpv4(bytes);
    if (embedded !== null) return isBlockedAddress(embedded);
    return BLOCKED_IPV6.some(([network, bits]) => inRange(bytes, ipv6Bytes(network), bits));
  }
  return true; // not an IP address at all
}

export type Resolver = (host: string) => Promise<string[]>;

const systemResolver: Resolver = async (host) => (await lookup(host, { all: true, verbatim: true })).map((entry) => entry.address);

/**
 * Whether the browser may make this request: non-network schemes (data:, blob:, about:) are fine;
 * http(s) only to hosts whose every address is public. Unresolvable hosts are refused.
 */
export async function requestAllowed(url: string, resolve: Resolver = systemResolver, cache = new Map<string, boolean>()): Promise<boolean> {
  let parsed: URL;
  try {
    parsed = new URL(url);
  } catch {
    return false;
  }
  if (['data:', 'blob:', 'about:'].includes(parsed.protocol)) return true;
  if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return false;
  if (parsed.username || parsed.password) return false;

  const host = parsed.hostname.replace(/^\[|\]$/g, '').toLowerCase();
  if (cache.has(host)) return cache.get(host)!;

  let allowed: boolean;
  if (isIP(host)) {
    allowed = !isBlockedAddress(host);
  } else {
    try {
      const addresses = await resolve(host);
      allowed = addresses.length > 0 && addresses.every((address) => !isBlockedAddress(address));
    } catch {
      allowed = false;
    }
  }
  cache.set(host, allowed);
  return allowed;
}

export interface EgressProxy {
  /** Chromium launch arguments that send every connection through the proxy, loopback included. */
  args: string[];
  close(): Promise<void>;
}

/**
 * A local HTTP proxy (plain requests and CONNECT tunnels) that refuses any destination resolving to a
 * blocked address and pins each connection to the address it checked.
 */
export async function startEgressProxy(options: {
  resolve?: Resolver;
  onBlocked?: (host: string) => void;
  /** Tests only: treat an address as public. */
  isBlocked?: (ip: string) => boolean;
} = {}): Promise<EgressProxy> {
  const resolve = options.resolve ?? systemResolver;
  const blocked = options.isBlocked ?? isBlockedAddress;

  async function checkedAddress(hostname: string): Promise<string | null> {
    const host = hostname.replace(/^\[|\]$/g, '').toLowerCase();
    if (isIP(host)) return blocked(host) ? null : host;
    let addresses: string[];
    try {
      addresses = await resolve(host);
    } catch {
      return null;
    }
    return addresses.length > 0 && addresses.every((address) => !blocked(address)) ? addresses[0] : null;
  }

  const refuse = (host: string) => options.onBlocked?.(host);

  const server = createServer(async (incoming: IncomingMessage, outgoing) => {
    let target: URL;
    try {
      target = new URL(incoming.url ?? '');
    } catch {
      outgoing.writeHead(400).end();
      return;
    }
    const address = target.protocol === 'http:' ? await checkedAddress(target.hostname) : null;
    if (address === null) {
      refuse(target.hostname);
      outgoing.writeHead(403, { 'Content-Type': 'text/plain' }).end('Blocked by the CanvasCue renderer.');
      return;
    }
    const headers: Record<string, string | string[] | undefined> = { ...incoming.headers, host: target.host };
    delete headers['proxy-connection'];
    const upstream = httpRequest(
      { host: address, port: Number(target.port || 80), method: incoming.method, path: target.pathname + target.search, headers, setHost: false },
      (response) => {
        outgoing.writeHead(response.statusCode ?? 502, response.headers);
        response.pipe(outgoing);
      },
    );
    upstream.on('error', () => {
      if (!outgoing.headersSent) outgoing.writeHead(502);
      outgoing.end();
    });
    incoming.pipe(upstream);
  });

  server.on('connect', async (incoming: IncomingMessage, socket, head: Buffer) => {
    const match = (incoming.url ?? '').match(/^\[?([^\]]+?)\]?:(\d+)$/);
    const address = match ? await checkedAddress(match[1]) : null;
    if (!match || address === null) {
      refuse(match ? match[1] : String(incoming.url));
      socket.end('HTTP/1.1 403 Forbidden\r\n\r\n');
      return;
    }
    const upstream = connect(Number(match[2]), address, () => {
      socket.write('HTTP/1.1 200 Connection Established\r\n\r\n');
      if (head.length > 0) upstream.write(head);
      upstream.pipe(socket);
      socket.pipe(upstream);
    });
    upstream.on('error', () => socket.destroy());
    socket.on('error', () => upstream.destroy());
  });

  await new Promise<void>((done) => server.listen(0, '127.0.0.1', done));
  const { port } = server.address() as AddressInfo;

  return {
    // "<-loopback>" removes Chromium's built-in bypass for localhost, so loopback goes through the proxy too.
    args: [`--proxy-server=http://127.0.0.1:${port}`, '--proxy-bypass-list=<-loopback>'],
    close: () => new Promise<void>((done) => server.close(() => done())),
  };
}
