import dns from 'node:dns';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';

export const MAX_YML_BYTES = 32 * 1024 * 1024; // 32 MiB

export class SsrfBlockedError extends Error {
  constructor(message) {
    super(message);
    this.name = 'SsrfBlockedError';
    this.code = 'ERR_MRM_SSRF_BLOCKED';
  }
}

const BLOCKED_HOSTNAMES = new Set([
  'localhost',
  'localhost.localdomain',
  'ip6-localhost',
  'ip6-loopback',
  'metadata.google.internal',
  'metadata',
  'instance-data',
]);

/**
 * Parse single part of inet_aton IPv4 notation (decimal, octal 0..., or hex 0x...).
 * Returns null if not a pure non-negative integer literal.
 */
function parseInetPart(token) {
  if (!token) return null;
  if (/^0x[0-9a-f]+$/i.test(token)) {
    const val = Number.parseInt(token.slice(2), 16);
    return Number.isSafeInteger(val) && val >= 0 ? val : null;
  }
  if (/^0[0-7]+$/.test(token)) {
    const val = Number.parseInt(token.slice(1), 8);
    return Number.isSafeInteger(val) && val >= 0 ? val : null;
  }
  if (/^(?:0|[1-9]\d*)$/.test(token)) {
    const val = Number.parseInt(token, 10);
    return Number.isSafeInteger(val) && val >= 0 ? val : null;
  }
  return null;
}

/**
 * Parse standard, shorthand (e.g. 127.1, 10.0.1), integer (2130706433), octal, or hex IPv4 into uint32.
 * Returns null if the string is not an IPv4 representation.
 */
export function parseIpv4Flexible(rawHost) {
  if (typeof rawHost !== 'string') return null;
  const host = rawHost.trim().replace(/\.$/, '');
  if (!host || host.includes(':')) return null;

  const parts = host.split('.');
  if (parts.length < 1 || parts.length > 4) return null;

  const nums = [];
  for (const p of parts) {
    const n = parseInetPart(p);
    if (n === null) return null;
    nums.push(n);
  }

  if (nums.length === 1) {
    if (nums[0] > 0xffffffff) return null;
    return nums[0] >>> 0;
  }
  if (nums.length === 2) {
    if (nums[0] > 0xff || nums[1] > 0xffffff) return null;
    return (((nums[0] << 24) | nums[1]) >>> 0);
  }
  if (nums.length === 3) {
    if (nums[0] > 0xff || nums[1] > 0xff || nums[2] > 0xffff) return null;
    return (((nums[0] << 24) | (nums[1] << 16) | nums[2]) >>> 0);
  }
  if (nums[0] > 0xff || nums[1] > 0xff || nums[2] > 0xff || nums[3] > 0xff) {
    return null;
  }
  return (((nums[0] << 24) | (nums[1] << 16) | (nums[2] << 8) | nums[3]) >>> 0);
}

/**
 * Check if a 32-bit unsigned IPv4 integer belongs to any private, loopback, link-local, or reserved range.
 */
export function isBlockedIpv4Int(u32) {
  const v = u32 >>> 0;
  const first = v >>> 24;
  if (first === 0) return true; // 0.0.0.0/8
  if (first === 10) return true; // 10.0.0.0/8
  if (first === 127) return true; // 127.0.0.0/8
  if ((v & 0xffc00000) >>> 0 === 0x64400000) return true; // 100.64.0.0/10 (CGNAT)
  if ((v >>> 16) === 0xa9fe) return true; // 169.254.0.0/16 (Link-local / Cloud IMDS)
  if ((v & 0xfff00000) >>> 0 === 0xac100000) return true; // 172.16.0.0/12
  if ((v >>> 8) === 0xc00000) return true; // 192.0.0.0/24
  if ((v >>> 8) === 0xc00002) return true; // 192.0.2.0/24 (TEST-NET-1)
  if ((v >>> 16) === 0xc0a8) return true; // 192.168.0.0/16
  if ((v & 0xfffe0000) >>> 0 === 0xc6120000) return true; // 198.18.0.0/15
  if ((v >>> 8) === 0xc63364) return true; // 198.51.100.0/24 (TEST-NET-2)
  if ((v >>> 8) === 0xcb0071) return true; // 203.0.113.0/24 (TEST-NET-3)
  if ((v >>> 28) >= 14) return true; // 224.0.0.0/4 multicast + 240.0.0.0/4 reserved/broadcast
  return false;
}

/**
 * Parse IPv6 string into 8 uint16 groups, supporting :: compression and embedded IPv4 suffix.
 */
export function parseIpv6Groups(rawIp) {
  if (typeof rawIp !== 'string') return null;
  const cleaned = rawIp.trim().replace(/^\[|\]$/g, '');
  if (!cleaned.includes(':')) return null;
  if (cleaned.includes('%')) {
    // Reject zone-indexed IPv6 (always link-local/interface-scoped)
    return 'ZONE_INDEX';
  }

  let working = cleaned;
  const lastColon = working.lastIndexOf(':');
  const tail = working.slice(lastColon + 1);
  if (tail.includes('.')) {
    const v4 = parseIpv4Flexible(tail);
    if (v4 === null) return null;
    const hi = ((v4 >>> 16) & 0xffff).toString(16);
    const lo = (v4 & 0xffff).toString(16);
    working = `${working.slice(0, lastColon + 1)}${hi}:${lo}`;
  }

  const dblParts = working.split('::');
  if (dblParts.length > 2) return null;

  const parseSide = (side) => {
    if (!side) return [];
    const tokens = side.split(':');
    const out = [];
    for (const t of tokens) {
      if (!/^[0-9a-f]{1,4}$/i.test(t)) return null;
      out.push(Number.parseInt(t, 16));
    }
    return out;
  };

  if (dblParts.length === 1) {
    const groups = parseSide(dblParts[0]);
    return groups && groups.length === 8 ? groups : null;
  }

  const left = parseSide(dblParts[0]);
  const right = parseSide(dblParts[1]);
  if (!left || !right || left.length + right.length >= 8) return null;
  const zeros = new Array(8 - left.length - right.length).fill(0);
  return [...left, ...zeros, ...right];
}

/**
 * Check if an IPv6 address belongs to loopback, unspecified, ULA, link-local, multicast, or mapped private IPv4.
 */
export function isBlockedIpv6(ip) {
  const groups = parseIpv6Groups(ip);
  if (groups === 'ZONE_INDEX') return true;
  if (!groups) return false;

  const allZeroFirst5 = groups[0] === 0 && groups[1] === 0 && groups[2] === 0 && groups[3] === 0 && groups[4] === 0;
  const allZeroFirst6 = allZeroFirst5 && groups[5] === 0;

  // :: (unspecified) and ::1 (loopback)
  if (allZeroFirst6 && groups[6] === 0 && (groups[7] === 0 || groups[7] === 1)) {
    return true;
  }

  // IPv4-mapped ::ffff:0:0/96
  if (allZeroFirst5 && groups[5] === 0xffff) {
    const v4 = (((groups[6] << 16) | groups[7]) >>> 0);
    return isBlockedIpv4Int(v4);
  }

  // IPv4-compatible ::/96
  if (allZeroFirst6) {
    const v4 = (((groups[6] << 16) | groups[7]) >>> 0);
    return isBlockedIpv4Int(v4);
  }

  // NAT64 well-known prefix 64:ff9b::/96
  if (groups[0] === 0x0064 && groups[1] === 0xff9b && groups[2] === 0 && groups[3] === 0 && groups[4] === 0 && groups[5] === 0) {
    const v4 = (((groups[6] << 16) | groups[7]) >>> 0);
    return isBlockedIpv4Int(v4);
  }

  // 6to4 2002::/16
  if (groups[0] === 0x2002) {
    const v4 = (((groups[1] << 16) | groups[2]) >>> 0);
    return isBlockedIpv4Int(v4);
  }

  // ULA fc00::/7 (fc00:: - fdff::)
  if ((groups[0] & 0xfe00) === 0xfc00) return true;
  // Link-local fe80::/10
  if ((groups[0] & 0xffc0) === 0xfe80) return true;
  // Site-local deprecated fec0::/10
  if ((groups[0] & 0xffc0) === 0xfec0) return true;
  // Multicast ff00::/8
  if ((groups[0] & 0xff00) === 0xff00) return true;
  // Documentation 2001:db8::/32
  if (groups[0] === 0x2001 && groups[1] === 0x0db8) return true;

  return false;
}

/**
 * Return true if the IP (IPv4 standard/shorthand or IPv6) is private/internal/reserved.
 */
export function isBlockedIp(hostOrIp) {
  if (typeof hostOrIp !== 'string') return true;
  const trimmed = hostOrIp.trim().replace(/^\[|\]$/g, '');
  if (!trimmed) return true;

  const v4 = parseIpv4Flexible(trimmed);
  if (v4 !== null) {
    return isBlockedIpv4Int(v4);
  }

  if (trimmed.includes(':')) {
    const groups = parseIpv6Groups(trimmed);
    if (!groups) return true;
    return isBlockedIpv6(trimmed);
  }

  return false;
}

/**
 * Synchronously validate a raw hostname/IP literal before DNS lookup.
 */
export function assertSafeHostLiteral(rawHost) {
  if (typeof rawHost !== 'string' || !rawHost.trim()) {
    throw new SsrfBlockedError('Empty hostname in URL');
  }
  const host = rawHost.trim().toLowerCase().replace(/^\[|\]$/g, '').replace(/\.$/, '');
  if (
    BLOCKED_HOSTNAMES.has(host) ||
    host.endsWith('.localhost') ||
    host.endsWith('.local') ||
    host.endsWith('.internal')
  ) {
    throw new SsrfBlockedError(`Blocked local/internal hostname: ${rawHost}`);
  }

  const v4 = parseIpv4Flexible(host);
  if (v4 !== null) {
    if (isBlockedIpv4Int(v4)) {
      throw new SsrfBlockedError(`Blocked private/loopback IPv4 address: ${rawHost}`);
    }
    return {
      isIpLiteral: true,
      address: `${(v4 >>> 24) & 255}.${(v4 >>> 16) & 255}.${(v4 >>> 8) & 255}.${v4 & 255}`,
      family: 4,
    };
  }

  if (host.includes(':')) {
    if (isBlockedIpv6(host)) {
      throw new SsrfBlockedError(`Blocked private/loopback IPv6 address: ${rawHost}`);
    }
    if (!net.isIPv6(host)) {
      throw new SsrfBlockedError(`Malformed IPv6 literal: ${rawHost}`);
    }
    return {
      isIpLiteral: true,
      address: host,
      family: 6,
    };
  }

  return { isIpLiteral: false, hostname: host };
}

/**
 * Validate URL and resolve + pin a verified public IP address (protects against DNS rebinding).
 */
export async function resolveAndValidateUrl(rawUrl, options = {}) {
  const { allowLocal = false, lookupFn = dns.promises.lookup } = options;

  let rawAuthorityHost = '';
  if (typeof rawUrl === 'string') {
    const m = rawUrl.trim().match(/^https?:\/\/([^/?#]+)/i);
    if (m) {
      const auth = m[1].includes('@') ? m[1].split('@').pop() : m[1];
      if (auth.startsWith('[')) {
        const end = auth.indexOf(']');
        rawAuthorityHost = end !== -1 ? auth.slice(1, end) : auth;
      } else {
        rawAuthorityHost = auth.split(':')[0];
      }
    }
  }

  let parsed;
  try {
    parsed = rawUrl instanceof URL ? rawUrl : new URL(String(rawUrl));
  } catch {
    throw new SsrfBlockedError(`Invalid URL: ${rawUrl}`);
  }

  if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
    throw new SsrfBlockedError(`Unsupported URL protocol "${parsed.protocol}" (only http/https allowed)`);
  }
  if (parsed.username || parsed.password) {
    throw new SsrfBlockedError('Credentials in YML feed URL are not allowed');
  }

  if (!allowLocal && rawAuthorityHost) {
    assertSafeHostLiteral(rawAuthorityHost);
  }

  const cleanHost = parsed.hostname.replace(/^\[|\]$/g, '');
  if (allowLocal) {
    if (net.isIP(cleanHost)) {
      return { url: parsed, pinnedIp: cleanHost, pinnedFamily: net.isIP(cleanHost) };
    }
    const records = await lookupFn(cleanHost, { all: true, verbatim: true });
    const list = Array.isArray(records) ? records : [records];
    if (!list.length || !list[0]?.address) {
      throw new SsrfBlockedError(`DNS lookup returned no addresses for ${cleanHost}`);
    }
    return { url: parsed, pinnedIp: list[0].address, pinnedFamily: list[0].family || net.isIP(list[0].address) || 4 };
  }

  const literalCheck = assertSafeHostLiteral(cleanHost);
  if (literalCheck.isIpLiteral) {
    return {
      url: parsed,
      pinnedIp: literalCheck.address,
      pinnedFamily: literalCheck.family,
    };
  }

  const records = await lookupFn(literalCheck.hostname, { all: true, verbatim: true });
  const list = Array.isArray(records) ? records : (records ? [records] : []);
  if (!list.length) {
    throw new SsrfBlockedError(`DNS resolution failed for ${literalCheck.hostname}`);
  }

  for (const rec of list) {
    if (!rec || !rec.address || isBlockedIp(rec.address)) {
      throw new SsrfBlockedError(
        `Blocked private/internal resolved IP (${rec?.address || 'unknown'}) for host ${literalCheck.hostname}`
      );
    }
  }

  const chosen = list[0];
  return {
    url: parsed,
    pinnedIp: chosen.address,
    pinnedFamily: chosen.family || net.isIP(chosen.address) || 4,
  };
}

/**
 * Fetch remote YML feed into a Buffer with SSRF protection, validated-IP pinning, and 32 MiB cap.
 */
export async function fetchYmlBuffer(targetUrl, options = {}) {
  const {
    allowLocal = false,
    maxBytes = MAX_YML_BYTES,
    timeoutMs = 15000,
    maxRedirects = 3,
    lookupFn = dns.promises.lookup,
  } = options;

  let currentUrl = String(targetUrl);

  for (let hop = 0; hop <= maxRedirects; hop++) {
    const { url, pinnedIp, pinnedFamily } = await resolveAndValidateUrl(currentUrl, {
      allowLocal,
      lookupFn,
    });

    const client = url.protocol === 'https:' ? https : http;
    const pinnedLookup = (_hostname, opts, cb) => {
      const callback = typeof opts === 'function' ? opts : cb;
      const wantAll = typeof opts === 'object' && opts !== null && Boolean(opts.all);
      if (wantAll) {
        callback(null, [{ address: pinnedIp, family: pinnedFamily }]);
      } else {
        callback(null, pinnedIp, pinnedFamily);
      }
    };

    const result = await new Promise((resolve, reject) => {
      const req = client.request(
        {
          protocol: url.protocol,
          hostname: url.hostname.replace(/^\[|\]$/g, ''),
          port: url.port || (url.protocol === 'https:' ? 443 : 80),
          path: `${url.pathname}${url.search}`,
          method: 'GET',
          lookup: pinnedLookup,
          servername: net.isIP(url.hostname.replace(/^\[|\]$/g, '')) ? undefined : url.hostname,
          headers: {
            Host: url.host,
            'User-Agent': 'mrm-vitrina/1.0.0 (+https://kurzemnek.ru/tools/vitrina)',
            Accept: 'application/xml, text/xml, */*;q=0.8',
            'Accept-Encoding': 'identity',
          },
          timeout: timeoutMs,
        },
        (res) => {
          const status = res.statusCode || 0;
          if ([301, 302, 303, 307, 308].includes(status) && res.headers.location) {
            res.resume();
            const nextUrl = new URL(res.headers.location, url).toString();
            resolve({ redirect: nextUrl });
            return;
          }
          if (status < 200 || status >= 300) {
            res.resume();
            reject(new Error(`HTTP ${status} when fetching YML feed from ${url.origin}${url.pathname}`));
            return;
          }

          const declaredLen = Number.parseInt(String(res.headers['content-length'] || ''), 10);
          if (Number.isFinite(declaredLen) && declaredLen > maxBytes) {
            res.destroy();
            reject(new Error(`YML feed exceeds maximum size of ${maxBytes} bytes (${declaredLen} bytes)`));
            return;
          }

          const chunks = [];
          let received = 0;
          res.on('data', (chunk) => {
            received += chunk.length;
            if (received > maxBytes) {
              res.destroy();
              reject(new Error(`YML stream exceeded maximum size limit of ${maxBytes} bytes`));
              return;
            }
            chunks.push(chunk);
          });
          res.on('end', () => {
            resolve({ buffer: Buffer.concat(chunks, received), pinnedIp });
          });
          res.on('error', reject);
        }
      );

      req.on('timeout', () => {
        req.destroy(new Error(`Timeout after ${timeoutMs}ms fetching YML feed`));
      });
      req.on('error', reject);
      req.end();
    });

    if (result.redirect) {
      if (hop === maxRedirects) {
        throw new Error(`Too many HTTP redirects (>${maxRedirects}) fetching YML feed`);
      }
      currentUrl = result.redirect;
      continue;
    }

    return result;
  }

  throw new Error('Failed to fetch YML feed');
}
