/*! MRM-Vitrina v1.0.0 (GPL-2.0-or-later) | 152-FZ first-party attribution */
(function () {
	'use strict';
	var COOKIE = 'kzmrm_attr_v1',
		CLICKS = ['yclid', 'ysclid', 'vkclid', 'rb_clickid', 'gclid'];

	function getCookie(name) {
		var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
		return m ? m[1] : '';
	}
	function clean(v, n) {
		return v ? String(v).replace(/[<>"'`\\;()]/g, '').trim().slice(0, n || 120) : '';
	}
	function token(v, n) {
		return v ? String(v).replace(/[^A-Za-z0-9_\-.:]/g, '').slice(0, n || 128) : '';
	}

	var st = {}, raw = getCookie(COOKIE), dirty = false;
	if (raw) {
		try { st = JSON.parse(decodeURIComponent(raw)) || {}; } catch (e) { st = {}; }
	}
	if (!st.land) {
		st.land = clean(location.pathname + location.search, 300);
		dirty = true;
	}

	if (typeof URLSearchParams !== 'undefined') {
		var q = new URLSearchParams(location.search), i, k, val;
		for (i = 0; i < CLICKS.length; i++) {
			k = CLICKS[i];
			val = token(q.get(k), 128);
			if (val && st[k] !== val) { st[k] = val; dirty = true; }
		}
		var s = clean(q.get('utm_source'), 100),
			m = clean(q.get('utm_medium'), 100),
			c = clean(q.get('utm_campaign'), 120);
		if (s || m || c) {
			if (!st.f_src && !st.f_med && !st.f_cmp) {
				if (s) st.f_src = s;
				if (m) st.f_med = m;
				if (c) st.f_cmp = c;
			}
			if (s) st.l_src = s;
			if (m) st.l_med = m;
			if (c) st.l_cmp = c;
			dirty = true;
		}
	}

	var ym = token(decodeURIComponent(getCookie('_ym_uid')), 64);
	if (ym && st.ym_uid !== ym) { st.ym_uid = ym; dirty = true; }

	if (dirty) {
		document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(st)) +
			'; max-age=7776000; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}

	function inject() {
		if (window.kzmrmAttrConfig && window.kzmrmAttrConfig.injectForms === false) return;
		var fields = {
			kzmrm_yclid: st.yclid,
			kzmrm_ysclid: st.ysclid,
			kzmrm_vkclid: st.vkclid,
			kzmrm_rb_clickid: st.rb_clickid,
			kzmrm_gclid: st.gclid,
			kzmrm_ym_uid: st.ym_uid || ym,
			kzmrm_first_utm_source: st.f_src,
			kzmrm_first_utm_medium: st.f_med,
			kzmrm_first_utm_campaign: st.f_cmp,
			kzmrm_last_utm_source: st.l_src,
			kzmrm_last_utm_medium: st.l_med,
			kzmrm_last_utm_campaign: st.l_cmp,
			kzmrm_landing_page: st.land
		};
		var forms = document.querySelectorAll('form.wpcf7-form,form.wpforms-form,form[method="post"],form[method="POST"]');
		for (var f = 0; f < forms.length; f++) {
			if (forms[f].getAttribute('role') === 'search') continue;
			for (var key in fields) {
				if (!fields[key]) continue;
				var el = forms[f].querySelector('input[name="' + key + '"]');
				if (!el) {
					el = document.createElement('input');
					el.type = 'hidden';
					el.name = key;
					forms[f].appendChild(el);
				}
				el.value = fields[key];
			}
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', inject);
	else inject();
})();
