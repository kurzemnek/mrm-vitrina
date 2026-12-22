import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import path from 'node:path';
import vm from 'node:vm';
import { buildAttributionSnippet } from '../src/index.mjs';

const UNIVERSAL_JS_PATH = path.resolve('src/browser/mrm-vitrina-attr.js');
const INSALES_JS_PATH = path.resolve('insales/insales-scripttag.js');

/**
 * Lightweight browser DOM + Cookie jar harness for multi-page attribution testing.
 */
function createBrowserHarness(initialUrl = 'https://shop.example.ru/') {
  const cookieJar = new Map();
  const lastCookieDirectives = new Map();
  const inputs = [];
  const forms = [];

  const createInput = (attrs = {}) => {
    const attrMap = { ...attrs };
    return {
      tagName: 'INPUT',
      type: attrMap.type || 'hidden',
      name: attrMap.name || '',
      value: attrMap.value || '',
      getAttribute(k) {
        if (k === 'name') return this.name;
        return attrMap[k] ?? null;
      },
      setAttribute(k, v) {
        attrMap[k] = String(v);
        if (k === 'name') this.name = String(v);
      },
    };
  };

  const createForm = (attrs = {}) => {
    const children = [];
    const form = {
      tagName: 'FORM',
      className: attrs.className || '',
      children,
      getAttribute(k) {
        return attrs[k] ?? null;
      },
      appendChild(el) {
        children.push(el);
        inputs.push(el);
        return el;
      },
      querySelector(sel) {
        const m = sel.match(/^input\[name="([^"]+)"\]$/);
        if (m) {
          return children.find((c) => c.name === m[1]) || null;
        }
        return null;
      },
    };
    forms.push(form);
    return form;
  };

  let currentUrl = new URL(initialUrl);

  const document = {
    get cookie() {
      return [...cookieJar.entries()].map(([k, v]) => `${k}=${v}`).join('; ');
    },
    set cookie(raw) {
      const parts = String(raw).split(';').map((s) => s.trim());
      const [nv, ...directives] = parts;
      const eq = nv.indexOf('=');
      if (eq > 0) {
        const name = nv.slice(0, eq);
        const val = nv.slice(eq + 1);
        cookieJar.set(name, val);
        lastCookieDirectives.set(name, directives.join('; '));
      }
    },
    createElement(tag) {
      if (String(tag).toLowerCase() === 'input') return createInput();
      return {};
    },
    querySelectorAll(selector) {
      if (selector.includes('input[')) return inputs;
      if (selector.includes('form')) return forms;
      return [];
    },
    addEventListener() {},
  };

  const window = {
    document,
    get location() {
      return {
        protocol: currentUrl.protocol,
        hostname: currentUrl.hostname,
        pathname: currentUrl.pathname,
        search: currentUrl.search,
        href: currentUrl.href,
      };
    },
  };

  return {
    window,
    document,
    cookieJar,
    lastCookieDirectives,
    inputs,
    forms,
    createInput: (attrs) => {
      const inp = createInput(attrs);
      inputs.push(inp);
      return inp;
    },
    createForm,
    navigate(nextUrl) {
      currentUrl = new URL(nextUrl, currentUrl);
    },
    setServerCookie(name, value) {
      cookieJar.set(name, encodeURIComponent(value));
    },
    runScript(code) {
      vm.runInNewContext(code, { window, document, URLSearchParams, Object, JSON, Date, Math, RegExp, String, encodeURIComponent, decodeURIComponent });
    },
  };
}

test('src/browser/mrm-vitrina-attr.js is < 3.5 KiB and makes zero external calls', async () => {
  const code = await fs.readFile(UNIVERSAL_JS_PATH, 'utf8');
  const bytes = Buffer.byteLength(code, 'utf8');
  assert.ok(bytes < 3584, `Expected mrm-vitrina-attr.js < 3584 bytes (3.5 KiB), got ${bytes}`);
  assert.ok(!/https?:\/\//i.test(code), 'Must not contain any hardcoded external URLs');
  assert.ok(!/\b(fetch|XMLHttpRequest|sendBeacon|WebSocket)\b/.test(code), 'Must make zero network calls');
});

test('insales/insales-scripttag.js is < 3.5 KiB and makes zero external calls', async () => {
  const code = await fs.readFile(INSALES_JS_PATH, 'utf8');
  const bytes = Buffer.byteLength(code, 'utf8');
  assert.ok(bytes < 3584, `Expected insales-scripttag.js < 3584 bytes (3.5 KiB), got ${bytes}`);
  assert.ok(!/https?:\/\//i.test(code), 'Must not contain any hardcoded external URLs');
  assert.ok(!/\b(fetch|XMLHttpRequest|sendBeacon|WebSocket)\b/.test(code), 'Must make zero network calls');
});

test('Preserves first-touch yclid/UTM across multi-page sessions, updates last-touch, and captures _ym_uid', async () => {
  const code = await fs.readFile(UNIVERSAL_JS_PATH, 'utf8');
  const browser = createBrowserHarness(
    'https://shop.example.ru/promo/espresso?yclid=174000111222333&utm_source=yandex&utm_medium=cpc&utm_campaign=brand_search'
  );

  // Page 1: First paid click from Yandex Direct
  browser.runScript(code);
  assert.ok(browser.cookieJar.has('mrm_attr_v1'), 'Sets first-party cookie mrm_attr_v1');
  const directives = browser.lastCookieDirectives.get('mrm_attr_v1');
  assert.ok(directives.includes('Max-Age=7776000'), '90-day Max-Age');
  assert.ok(directives.includes('SameSite=Lax'), 'SameSite=Lax');
  assert.ok(directives.includes('Secure'), 'Secure flag on HTTPS');

  // Page 2: Internal product page (no query params), Yandex Metrika initializes _ym_uid cookie
  browser.navigate('https://shop.example.ru/product/barista-pro');
  browser.setServerCookie('_ym_uid', '171000999888777666');
  browser.runScript(code);

  let payload = browser.window.MRMVitrina.getPayload();
  assert.equal(payload.mrm_yclid, '174000111222333', 'Preserves first-touch yclid on internal navigation');
  assert.equal(payload.mrm_ym_uid, '171000999888777666', 'Captures _ym_uid from first-party Metrika cookie');
  assert.equal(payload.mrm_first_utm, 'utm_source=yandex&utm_medium=cpc&utm_campaign=brand_search');
  assert.equal(payload.mrm_landing, 'shop.example.ru/promo/espresso');

  // Page 3: User returns 5 days later via VK Ads retargeting
  browser.navigate('https://shop.example.ru/cart?vkclid=vk_retarg_999&utm_source=vk&utm_medium=cpm&utm_campaign=retarget');
  browser.runScript(code);

  payload = browser.window.MRMVitrina.getPayload();
  assert.equal(payload.mrm_yclid, '174000111222333', 'First-touch yclid is NEVER overwritten by later retargeting');
  assert.equal(payload.mrm_vkclid, 'vk_retarg_999', 'Captures secondary click ID vkclid');
  assert.equal(payload.mrm_first_utm, 'utm_source=yandex&utm_medium=cpc&utm_campaign=brand_search', 'Preserves first UTM');
  assert.equal(payload.mrm_last_utm, 'utm_source=vk&utm_medium=cpm&utm_campaign=retarget', 'Updates last UTM');
  assert.equal(payload.mrm_landing, 'shop.example.ru/promo/espresso', 'Preserves initial landing page');
});

test('Upgrades initial untagged direct visit when visitor later clicks paid ad while keeping original landing', async () => {
  const code = await fs.readFile(UNIVERSAL_JS_PATH, 'utf8');
  const browser = createBrowserHarness('https://shop.example.ru/blog/how-to-choose');
  browser.runScript(code);

  browser.navigate('https://shop.example.ru/catalog?ysclid=ys_org_777&utm_source=yandex_organic');
  browser.runScript(code);

  const payload = browser.window.MRMVitrina.getPayload();
  assert.equal(payload.mrm_ysclid, 'ys_org_777');
  assert.equal(payload.mrm_first_utm, 'utm_source=yandex_organic');
  assert.equal(payload.mrm_landing, 'shop.example.ru/blog/how-to-choose');
});

test('Auto-populates standard HTML hidden inputs and data-mrm-attribution forms', async () => {
  const code = await fs.readFile(UNIVERSAL_JS_PATH, 'utf8');
  const browser = createBrowserHarness('https://shop.example.ru/?yclid=555111&gclid=g_222&rb_clickid=rb_333&utm_source=yandex');
  browser.setServerCookie('_ym_uid', '170000111222');

  const existingYclidInput = browser.createInput({ name: 'yclid' });
  const existingDataField = browser.createInput({ 'data-mrm-field': 'mrm_ym_uid' });
  const leadForm = browser.createForm({ 'data-mrm-attribution': 'true' });

  browser.runScript(code);

  assert.equal(existingYclidInput.value, '555111', 'Populates existing input[name="yclid"]');
  assert.equal(existingDataField.value, '170000111222', 'Populates input[data-mrm-field="mrm_ym_uid"]');
  assert.equal(leadForm.querySelector('input[name="mrm_yclid"]').value, '555111');
  assert.equal(leadForm.querySelector('input[name="mrm_gclid"]').value, 'g_222');
  assert.equal(leadForm.querySelector('input[name="mrm_rb_clickid"]').value, 'rb_333');
  assert.equal(leadForm.querySelector('input[name="mrm_first_utm"]').value, 'utm_source=yandex');
});

test('InSales connector binds order[fields_values_attributes] custom fields and Cart attributes', async () => {
  const insalesCode = await fs.readFile(INSALES_JS_PATH, 'utf8');
  const browser = createBrowserHarness(
    'https://insales-shop.ru/collection/all?yclid=888777666&utm_source=yandex&utm_medium=cpc'
  );
  browser.setServerCookie('_ym_uid', '17555000111');

  let cartAttrs = null;
  browser.window.Cart = {
    setAttributes(attrs) {
      cartAttrs = attrs;
    },
  };
  browser.window.MRM_INSALES_FIELDS = {
    mrm_yclid: '10451',
    mrm_ym_uid: '10452',
    mrm_first_utm: '10453',
  };

  const handleInput = browser.createInput({ 'data-handle': 'mrm_yclid', name: 'custom_yclid' });
  const checkoutForm = browser.createForm({ action: '/orders', className: 'co-checkout-order_form' });

  browser.runScript(insalesCode);

  assert.equal(handleInput.value, '888777666', 'Populates input[data-handle="mrm_yclid"]');
  assert.equal(
    checkoutForm.querySelector('input[name="order[fields_values_attributes][10451][field_id]"]').value,
    '10451'
  );
  assert.equal(
    checkoutForm.querySelector('input[name="order[fields_values_attributes][10451][value]"]').value,
    '888777666'
  );
  assert.equal(
    checkoutForm.querySelector('input[name="order[fields_values_attributes][10452][value]"]').value,
    '17555000111'
  );
  assert.equal(
    checkoutForm.querySelector('input[name="order[fields_values_attributes][10453][value]"]').value,
    'utm_source=yandex&utm_medium=cpc'
  );
  assert.ok(cartAttrs && cartAttrs.mrm_yclid === '888777666', 'Syncs attribution payload into InSales Cart.setAttributes');
});

test('Minified buildAttributionSnippet executes cleanly inside browser VM', () => {
  const js = buildAttributionSnippet({
    insales: true,
    fields: 'mrm_yclid=901,mrm_ym_uid=902',
    wrapScriptTag: false,
  });
  assert.ok(Buffer.byteLength(js, 'utf8') < 3584, 'Minified InSales snippet is < 3.5 KiB');

  const browser = createBrowserHarness('https://demo.myinsales.ru/?yclid=321654987');
  const checkoutForm = browser.createForm({ action: '/orders' });
  browser.runScript(js);

  assert.equal(
    checkoutForm.querySelector('input[name="order[fields_values_attributes][901][value]"]').value,
    '321654987'
  );
});
