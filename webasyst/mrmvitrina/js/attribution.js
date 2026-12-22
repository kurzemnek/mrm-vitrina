/*! MRM-Vitrina Webasyst First-Party Attribution v1.0.0 | MIT | Zero external calls */
(function () {
  'use strict';
  var COOKIE = 'wa_mrm_attr_v1';
  var MAX_AGE = 7776000;
  var UTMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
  var CLICKS = ['yclid', 'ysclid', 'vkclid', 'rb_clickid', 'gclid'];

  function clean(v, max) {
    return v ? String(v).replace(/[\x00-\x1f\x7f<>"]/g, '').trim().slice(0, max || 128) : '';
  }

  function getCookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
    if (!m) return '';
    try { return decodeURIComponent(m[1]); } catch (e) { return ''; }
  }

  function setCookie(val) {
    var sec = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = COOKIE + '=' + encodeURIComponent(val) + '; Max-Age=' + MAX_AGE + '; Path=/; SameSite=Lax' + sec;
  }

  function readState() {
    var raw = getCookie(COOKIE);
    if (raw) {
      try {
        var p = JSON.parse(raw);
        if (p && typeof p === 'object') return p;
      } catch (e) {}
    }
    return { v: 1, f: null, l: null, ym_uid: '' };
  }

  function parseQuery() {
    var out = { clicks: {}, utm: [], has: false };
    if (!location.search || location.search.length < 2) return out;
    var sp, i, k, v;
    try { sp = new URLSearchParams(location.search); } catch (e) { return out; }
    for (i = 0; i < CLICKS.length; i++) {
      k = CLICKS[i];
      v = clean(sp.get(k), 128);
      if (v && /^[A-Za-z0-9._-]+$/.test(v)) { out.clicks[k] = v; out.has = true; }
    }
    for (i = 0; i < UTMS.length; i++) {
      k = UTMS[i];
      v = clean(sp.get(k), 96);
      if (v) { out.utm.push(k + '=' + v); out.has = true; }
    }
    return out;
  }

  function sync() {
    var st = readState();
    var q = parseQuery();
    var now = Math.floor(Date.now() / 1000);
    var ym = clean(getCookie('_ym_uid'), 64);
    if (ym && /^[0-9A-Za-z._-]+$/.test(ym)) st.ym_uid = ym;

    var touch = null;
    if (q.has) {
      touch = Object.assign({ ts: now }, q.clicks);
      if (q.utm.length) touch.utm = q.utm.join('&');
    }
    var land = clean(location.hostname + location.pathname, 240) || '/';
    if (!st.f) {
      st.f = touch ? Object.assign({ landing: land }, touch) : { landing: land, ts: now };
    } else if (touch && !st.f.yclid && !st.f.ysclid && !st.f.vkclid && !st.f.utm) {
      st.f = Object.assign({ landing: st.f.landing || land }, touch);
    }
    if (touch) st.l = touch;
    else if (!st.l && st.f) st.l = { ts: st.f.ts };

    setCookie(JSON.stringify(st));
  }

  try {
    sync();
    if (!getCookie('_ym_uid') && window.addEventListener) {
      window.addEventListener('load', function () { setTimeout(sync, 1200); }, { once: true });
    }
  } catch (e) {}
})();
