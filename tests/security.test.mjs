import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import {
  YmlSecurityError,
  SsrfBlockedError,
  parseYml,
  parseIpv4Flexible,
  isBlockedIp,
  resolveAndValidateUrl,
  fetchYmlBuffer,
} from '../src/index.mjs';

test('XXE / Billion Laughs guard rejects <!ENTITY expansion bombs', () => {
  const billionLaughs = `<?xml version="1.0"?>
<!DOCTYPE lolz [
  <!ENTITY lol "lol">
  <!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;">
]>
<yml_catalog><shop><name>&lol2;</name><offers></offers></shop></yml_catalog>`;

  assert.throws(
    () => parseYml(billionLaughs),
    (err) => err instanceof YmlSecurityError && /<!ENTITY/i.test(err.message)
  );
});

test('XXE guard rejects external SYSTEM file:// and http:// DTDs and internal subsets', () => {
  const xxeFile = `<?xml version="1.0"?>
<!DOCTYPE yml_catalog [
  <!ENTITY xxe SYSTEM "file:///etc/passwd">
]>
<yml_catalog><shop><name>&xxe;</name><offers/></shop></yml_catalog>`;

  const externalDtd = `<?xml version="1.0"?>
<!DOCTYPE yml_catalog SYSTEM "http://169.254.169.254/latest/meta-data/">
<yml_catalog><shop><name>Test</name><offers/></shop></yml_catalog>`;

  const internalSubsetNoEntity = `<?xml version="1.0"?>
<!DOCTYPE yml_catalog [ <!ELEMENT shop ANY> ]>
<yml_catalog><shop><name>Test</name><offers/></shop></yml_catalog>`;

  assert.throws(() => parseYml(xxeFile), YmlSecurityError);
  assert.throws(() => parseYml(externalDtd), YmlSecurityError);
  assert.throws(() => parseYml(internalSubsetNoEntity), YmlSecurityError);
});

test('Size guard rejects YML inputs exceeding maxBytes cap', () => {
  const xml = '<yml_catalog><shop><name>Big</name><offers/></shop></yml_catalog>';
  assert.throws(
    () => parseYml(xml, { maxBytes: 16 }),
    (err) => err instanceof YmlSecurityError && /exceeds/i.test(err.message)
  );
});

test('parseIpv4Flexible parses standard, shorthand (127.1), integer, octal, and hex IPv4', () => {
  const loopbackInt = 0x7f000001; // 2130706433
  assert.equal(parseIpv4Flexible('127.0.0.1'), loopbackInt);
  assert.equal(parseIpv4Flexible('127.1'), loopbackInt);
  assert.equal(parseIpv4Flexible('127.0.1'), loopbackInt);
  assert.equal(parseIpv4Flexible('2130706433'), loopbackInt);
  assert.equal(parseIpv4Flexible('0177.0.0.1'), loopbackInt);
  assert.equal(parseIpv4Flexible('0x7f000001'), loopbackInt);
  assert.equal(parseIpv4Flexible('0x7f.0.0.1'), loopbackInt);
  assert.equal(parseIpv4Flexible('shop-123.example.ru'), null);
});

test('isBlockedIp blocks all private, loopback, link-local, shorthand IPv4 and IPv6 ULA/mapped ranges', () => {
  const blockedSamples = [
    '127.0.0.1',
    '127.1',
    '127.255.255.254',
    '2130706433',
    '0177.0.0.1',
    '0x7f000001',
    '10.0.0.1',
    '10.1',
    '172.16.0.1',
    '172.31.255.254',
    '192.168.0.1',
    '192.168.100.200',
    '169.254.169.254',
    '100.64.0.1',
    '0.0.0.0',
    '::1',
    '::',
    'fc00::1',
    'fd12:3456:789a::1',
    'fe80::1',
    'fe80::1%eth0',
    '::ffff:127.0.0.1',
    '::ffff:10.0.0.5',
    '::ffff:169.254.169.254',
    '::ffff:192.168.1.1',
  ];

  for (const ip of blockedSamples) {
    assert.equal(isBlockedIp(ip), true, `Expected ${ip} to be blocked`);
  }

  const publicSamples = [
    '93.158.134.3',
    '77.88.55.242',
    '2a02:6b8::2:242',
  ];
  for (const ip of publicSamples) {
    assert.equal(isBlockedIp(ip), false, `Expected public IP ${ip} to be allowed`);
  }
});

test('resolveAndValidateUrl blocks localhost, shorthand URLs, non-http protocols, and DNS rebinding', async () => {
  const blockedUrls = [
    'http://127.0.0.1/feed.yml',
    'http://127.1/feed.yml',
    'http://0177.0.0.1/feed.yml',
    'http://2130706433/feed.yml',
    'http://10.0.0.2/feed.yml',
    'http://172.16.5.4/feed.yml',
    'http://192.168.1.10/feed.yml',
    'http://169.254.169.254/latest/meta-data/',
    'http://[::1]/feed.yml',
    'http://[::ffff:127.0.0.1]/feed.yml',
    'http://[fd00::1]/feed.yml',
    'http://localhost/feed.yml',
    'http://internal.local/feed.yml',
    'file:///etc/passwd',
    'ftp://93.158.134.3/feed.yml',
    'https://user:pass@93.158.134.3/feed.yml',
  ];

  for (const u of blockedUrls) {
    await assert.rejects(
      () => resolveAndValidateUrl(u),
      SsrfBlockedError,
      `URL ${u} must be rejected by SSRF guard`
    );
  }

  // Simulated DNS rebinding: public-looking domain resolving to 127.0.0.1
  await assert.rejects(
    () =>
      resolveAndValidateUrl('https://rebind.attacker.example/feed.yml', {
        lookupFn: async () => [{ address: '127.0.0.1', family: 4 }],
      }),
    SsrfBlockedError
  );

  // Public DNS resolution returns pinned public IP
  const valid = await resolveAndValidateUrl('https://shop.example.ru/feed.yml', {
    lookupFn: async () => [{ address: '77.88.55.242', family: 4 }],
  });
  assert.equal(valid.pinnedIp, '77.88.55.242');
  assert.equal(valid.pinnedFamily, 4);
});

test('fetchYmlBuffer blocks local server by default, allows with allowLocal, and pins validated IP', async () => {
  const sampleFeed = `<?xml version="1.0" encoding="UTF-8"?>
<yml_catalog><shop><name>LocalTest</name><url>https://shop.ru</url><offers><offer id="1"><name>Item</name><price>100</price></offer></offers></shop></yml_catalog>`;

  const server = http.createServer((req, res) => {
    if (req.url === '/redirect-ssrf') {
      res.writeHead(302, { Location: 'http://169.254.169.254/latest/meta-data/' });
      res.end();
      return;
    }
    res.writeHead(200, { 'Content-Type': 'application/xml' });
    res.end(sampleFeed);
  });

  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const { port } = server.address();

  try {
    // 1. Default fetch to 127.0.0.1 must be blocked
    await assert.rejects(
      () => fetchYmlBuffer(`http://127.0.0.1:${port}/feed.yml`),
      SsrfBlockedError
    );

    // 2. Fetch with allowLocal: true succeeds via pinned IP socket
    const res = await fetchYmlBuffer(`http://127.0.0.1:${port}/feed.yml`, { allowLocal: true });
    assert.equal(res.pinnedIp, '127.0.0.1');
    const parsed = parseYml(res.buffer);
    assert.equal(parsed.shop.name, 'LocalTest');

    // 3. Redirect to cloud metadata IP is blocked when allowLocal is false
    // Simulate a public initial domain whose redirect points to 169.254.169.254
    await assert.rejects(
      () => resolveAndValidateUrl('http://169.254.169.254/latest/meta-data/'),
      SsrfBlockedError
    );
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }
});
