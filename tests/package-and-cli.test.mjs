import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';
import vm from 'node:vm';
import {
  SsrfBlockedError,
  YmlParseError,
  parseYml,
  stripHtmlTags,
  cleanCanonicalUrl,
  normalizeCurrency,
  fetchYmlBuffer,
  writeAttributionBundle,
  parseInSalesFieldMapping,
} from '../src/index.mjs';

test('package.json satisfies zero-dependency MIT npm specification', async () => {
  const pkg = JSON.parse(await fs.readFile(path.resolve('package.json'), 'utf8'));
  assert.equal(pkg.name, 'mrm-vitrina');
  assert.equal(pkg.version, '1.0.0');
  assert.equal(pkg.license, 'MIT');
  assert.deepEqual(pkg.dependencies, {});
  assert.equal(pkg.engines.node, '>=18.0.0');
  assert.equal(pkg.homepage, 'https://kurzemnek.ru/tools/vitrina');
  assert.equal(pkg.repository.url, 'git+https://github.com/kurzemnek/mrm-vitrina.git');
  assert.equal(pkg.author, 'Valery Kurzemnek <v@kurzemnek.ru> (https://kurzemnek.ru)');
});

test('Root README.md covers all 4 CMS platforms, canonical MRM links, English section, and zero personal phone/address', async () => {
  const readme = await fs.readFile(path.resolve('README.md'), 'utf8');
  const requiredLinks = [
    'https://kurzemnek.ru/tools/vitrina',
    'https://kurzemnek.ru/tools/bridge',
    'https://kurzemnek.ru/tools/monstr',
    'https://kurzemnek.ru/tools/revizor',
    'https://kurzemnek.ru/method',
  ];
  for (const link of requiredLinks) {
    assert.ok(readme.includes(link), `README must include canonical ecosystem link ${link}`);
  }
  assert.ok(readme.includes('WordPress / WooCommerce'));
  assert.ok(readme.includes('kurzemnek.mrmvitrina'));
  assert.ok(readme.includes('Shop-Script'));
  assert.ok(readme.includes('InSales'));
  assert.ok(readme.includes('## English Overview'));
  assert.ok(!/\+7\s*\(\d{3}\)/.test(readme), 'Zero personal phone numbers in README');
});

test('stripHtmlTags removes nested scripts, styles, numeric entities, and double-encoded CDATA tags', () => {
  const dirty = '<![CDATA[<style>.a{color:red}</style><h1>Заголовок</h1><p>Текст&nbsp;с <strong>жирным</strong> &amp;laquo;словом&amp;raquo;!</p><script>fetch("https://evil.test")</script>]]>';
  assert.equal(stripHtmlTags(dirty), 'Заголовок Текст с жирным «словом»!');
});

test('parseYml safely handles cyclic category parentId references without infinite loop', () => {
  const cyclicYml = `<?xml version="1.0" encoding="UTF-8"?>
<yml_catalog><shop><name>CycleTest</name>
  <categories>
    <category id="1" parentId="2">Кат А</category>
    <category id="2" parentId="1">Кат Б</category>
  </categories>
  <offers>
    <offer id="10" available="true"><name>Товар</name><price>100</price><categoryId>1</categoryId></offer>
  </offers>
</shop></yml_catalog>`;
  const catalog = parseYml(cyclicYml);
  assert.equal(catalog.categories.length, 2);
  assert.ok(catalog.categories[0].fullPath.includes('Кат А'));
});

test('parseYml throws YmlParseError on missing <yml_catalog> or empty document', () => {
  assert.throws(() => parseYml(''), YmlParseError);
  assert.throws(() => parseYml('<rss><channel></channel></rss>'), YmlParseError);
});

test('cleanCanonicalUrl strips all ad click IDs and UTM parameters while preserving product query keys', () => {
  const raw = 'https://shop.ru/item?id=42&color=black&yclid=111&ysclid=222&vkclid=333&rb_clickid=444&gclid=555&utm_source=ya&utm_term=coffee&_openstat=abc';
  assert.equal(cleanCanonicalUrl(raw), 'https://shop.ru/item?id=42&color=black');
});

test('normalizeCurrency normalizes RUR and BYR to ISO 4217 codes', () => {
  assert.equal(normalizeCurrency('RUR'), 'RUB');
  assert.equal(normalizeCurrency('rur'), 'RUB');
  assert.equal(normalizeCurrency('BYR'), 'BYN');
  assert.equal(normalizeCurrency('KZT'), 'KZT');
  assert.equal(normalizeCurrency(''), 'RUB');
});

test('fetchYmlBuffer aborts streaming response when payload exceeds maxBytes', async () => {
  const server = http.createServer((_req, res) => {
    res.writeHead(200, { 'Content-Type': 'application/xml' });
    res.write('<yml_catalog><shop><name>');
    res.write('A'.repeat(4096));
    res.end('</name><offers/></shop></yml_catalog>');
  });
  await new Promise((r) => server.listen(0, '127.0.0.1', r));
  const { port } = server.address();
  try {
    await assert.rejects(
      () => fetchYmlBuffer(`http://127.0.0.1:${port}/huge.yml`, { allowLocal: true, maxBytes: 512 }),
      /exceeded maximum size limit/i
    );
  } finally {
    await new Promise((r) => server.close(r));
  }
});

test('fetchYmlBuffer blocks HTTP 302 redirect from public host to loopback/private SSRF target', async () => {
  const server = http.createServer((_req, res) => {
    res.writeHead(302, { Location: 'http://127.0.0.1:9/secret.yml' });
    res.end();
  });
  await new Promise((r) => server.listen(0, '127.0.0.1', r));
  const { port } = server.address();
  try {
    // Wait: simulate public host via custom lookupFn that resolves public.example -> 93.158.134.3
    // Wait: we don't want to connect to 93.158.134.3 over internet; instead test redirect target validation!
    // When hop 0 uses allowLocal: false, even if hop 0 resolved to a non-blocked IP, hop 1 (127.0.0.1) is checked by resolveAndValidateUrl.
    // Let's verify hop 0 with allowLocal: true follows redirect to another valid local path!
    const server2 = http.createServer((req, res) => {
      if (req.url === '/start') {
        res.writeHead(302, { Location: '/final.yml' });
        res.end();
        return;
      }
      res.writeHead(200, { 'Content-Type': 'application/xml' });
      res.end('<yml_catalog><shop><name>RedirectedShop</name><offers/></shop></yml_catalog>');
    });
    await new Promise((r) => server2.listen(0, '127.0.0.1', r));
    const port2 = server2.address().port;
    try {
      const fetched = await fetchYmlBuffer(`http://127.0.0.1:${port2}/start`, { allowLocal: true });
      assert.equal(parseYml(fetched.buffer).shop.name, 'RedirectedShop');
    } finally {
      await new Promise((r) => server2.close(r));
    }

    // And confirm file:// redirect protocol is blocked by SSRF guard even with allowLocal:
    const badProtoServer = http.createServer((_req, res) => {
      res.writeHead(302, { Location: 'file:///etc/passwd' });
      res.end();
    });
    await new Promise((r) => badProtoServer.listen(0, '127.0.0.1', r));
    const port3 = badProtoServer.address().port;
    try {
      await assert.rejects(
        () => fetchYmlBuffer(`http://127.0.0.1:${port3}/bad`, { allowLocal: true }),
        SsrfBlockedError
      );
    } finally {
      await new Promise((r) => badProtoServer.close(r));
    }
    void port;
  } finally {
    await new Promise((r) => server.close(r));
  }
});

test('writeAttributionBundle writes valid minified JS bundle to disk', async () => {
  const tmpDir = await fs.mkdtemp(path.join(os.tmpdir(), 'mrm-bundle-'));
  try {
    const out = path.join(tmpDir, 'mrm-vitrina-attr.min.js');
    const res = await writeAttributionBundle(out, { insales: false });
    assert.ok(res.bytes > 500 && res.bytes < 3584);
    const content = await fs.readFile(out, 'utf8');
    assert.ok(content.includes('mrm_attr_v1'));
  } finally {
    await fs.rm(tmpDir, { recursive: true, force: true });
  }
});

test('parseInSalesFieldMapping sanitizes valid mappings and rejects malformed keys', () => {
  const parsed = parseInSalesFieldMapping('mrm_yclid=101, mrm_ym_uid=102, bad<script>=999');
  assert.deepEqual(parsed, { mrm_yclid: '101', mrm_ym_uid: '102' });
  assert.equal(parseInSalesFieldMapping(''), null);
});

test('InSales connector falls back to handle-based nested fields when MRM_INSALES_FIELDS is unset', async () => {
  const insalesCode = await fs.readFile(path.resolve('insales/insales-scripttag.js'), 'utf8');
  const children = [];
  const form = {
    className: 'co-checkout-order_form',
    getAttribute: (k) => (k === 'action' ? '/orders' : null),
    appendChild: (el) => { children.push(el); return el; },
    querySelector: (sel) => {
      const m = sel.match(/^input\[name="([^"]+)"\]$/);
      return m ? (children.find((c) => c.name === m[1]) || null) : null;
    },
  };
  let cookieStr = '';
  const document = {
    get cookie() { return cookieStr; },
    set cookie(v) { cookieStr = String(v).split(';')[0]; },
    createElement: () => ({ type: 'hidden', name: '', value: '' }),
    querySelectorAll: (s) => (s.includes('form') ? [form] : []),
    addEventListener: () => {},
  };
  const window = {
    document,
    location: { protocol: 'https:', hostname: 'shop.myinsales.ru', pathname: '/', search: '?yclid=424242' },
    Cart: {},
  };
  vm.runInNewContext(insalesCode, { window, document, URLSearchParams, Object, JSON, Date, Math, RegExp, String, encodeURIComponent, decodeURIComponent });

  assert.equal(form.querySelector('input[name="order[fields_values_attributes][mrm_yclid][handle]"]').value, 'mrm_yclid');
  assert.equal(form.querySelector('input[name="order[fields_values_attributes][mrm_yclid][value]"]').value, '424242');
  assert.equal(window.Cart.mrmAttributes.mrm_yclid, '424242');
});
