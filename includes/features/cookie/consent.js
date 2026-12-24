/**
 * Cookie consent in the browser. front.php prints this in the head, with its settings in window.snnConsentData.
 *
 * The page is the same for everybody (page caches): listed scripts, frames, style sheets and pictures arrive switched
 * off, the banner arrives hidden. This file reads the visitor's choice, switches on what was allowed and shows the banner
 * when something is open. A choice is stored per service under the service's own key, never by position: moving or
 * renaming a service changes nothing, a new or changed service is asked about again.
 * preview: the settings page shows the banner; nothing is stored and nothing runs. scan: the scanner; everything runs.
 */
(function (W, D) {
	'use strict';
	var C = W.snnConsentData;
	if (!C || W.snnConsent) { return; }
	var NAME = 'snn_consent', ran = {}, ready = false, banner, overlay, back = null;
	var open = C.items.filter(function (i) { return i.kind !== 'necessary'; });
	var asked = open.length ? open.map(function (i) { return i.k; }) : ['notice'];
	var choice = C.preview || C.scan ? {} : read();

	/* The stored choice */

	function cookie(name) {
		var hit = ('; ' + D.cookie).split('; ' + name + '=');
		return hit.length > 1 ? hit.pop().split(';')[0] : '';
	}
	function write(name, value, days, path, domain) {
		D.cookie = name + '=' + value + ';path=' + path + ';max-age=' + days * 86400 + ';SameSite=Lax' + (domain ? ';domain=' + domain : '') + (location.protocol === 'https:' ? ';Secure' : '');
	}
	function read() {
		var out = {}, kept;
		try {
			kept = JSON.parse(decodeURIComponent(cookie(NAME)));
			out = (kept.r || 0) === C.rev ? kept.c || {} : {}; // another number: everybody is asked again
		} catch (e) {
			// The banner before December 2026: only "Deny" can be trusted, a "yes" was stored by position.
			if (cookie('snn_cookie_accepted') === 'false' && !C.rev) { asked.forEach(function (k) { out[k] = 0; }); save(out); }
		}
		['snn_cookie_accepted', 'snn_cookie_services'].forEach(function (n) { if (cookie(n)) { write(n, '', 0, '/'); } });
		return out;
	}
	function save(map) {
		if (C.preview) { return; }
		var yes = Object.keys(map).some(function (k) { return map[k] === 1; });
		write(NAME, encodeURIComponent(JSON.stringify({ v: 1, r: C.rev, t: Math.round(Date.now() / 1000), c: map })), Math.round((yes ? C.yes : C.no) * 30.4), C.path);
	}
	function allowed(key) { return !!C.scan || choice[key] === 1; }
	function complete() { return asked.every(function (k) { return k in choice; }); }
	function kind(name) { return open.some(function (i) { return i.kind === name && allowed(i.k); }); }
	/** A line for the daily totals: accepted, denied or chosen. Nothing about the visitor. */
	function count(map) {
		var n = asked.filter(function (k) { return map[k]; }).length;
		if (C.count && !C.preview && open.length && navigator.sendBeacon) { navigator.sendBeacon(C.count, new URLSearchParams({ a: n === asked.length ? 'all' : n ? 'some' : 'none' })); }
	}

	/* Google and Microsoft: "denied" first, then the answer for each kind */

	function tell(first) {
		if (C.preview) { return; }
		var stats = kind('statistics') ? 'granted' : 'denied', ads = kind('marketing') ? 'granted' : 'denied';
		if (C.google) {
			W.dataLayer = W.dataLayer || [];
			W.gtag = W.gtag || function () { W.dataLayer.push(arguments); };
			if (first) { W.gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', wait_for_update: 500 }); }
			if (!first || complete()) { W.gtag('consent', 'update', { analytics_storage: stats, ad_storage: ads, ad_user_data: ads, ad_personalization: ads }); }
		}
		if (C.clarity) {
			W.clarity = W.clarity || function () { (W.clarity.q = W.clarity.q || []).push(arguments); };
			W.clarity('consentv2', { ad_Storage: ads, analytics_Storage: stats });
		}
	}

	/* The WP Consent API: other plugins ask it. "Functional" is what it calls necessary, "preferences" our Functional. */

	var told = false;
	function api() {
		if (C.preview || C.scan || typeof W.wp_set_consent !== 'function') { return; }
		if (!told) {
			told = true;
			W.wp_consent_type = 'optin';
			D.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
		}
		var answered = asked.some(function (k) { return k in choice; });
		[['functional', true], ['preferences', kind('functional')], ['statistics', kind('statistics')], ['statistics-anonymous', kind('statistics')], ['marketing', kind('marketing')]].forEach(function (c) {
			// Before the first answer nothing is stored; a yes left by another banner does not count.
			if (answered || !c[1] && cookie('wp_consent_' + c[0]) === 'allow') { W.wp_set_consent(c[0], c[1] ? 'allow' : 'deny'); }
		});
	}

	/* Which listed service an address belongs to: the same rule as SNN_Cookie_Consent::match() */

	function plain(url) { return url.replace(/^(https?:)?\/\/(www\.)?/i, ''); }
	function match(url) {
		if (!url || !C.items.length) { return []; }
		var full = url, path, exact = [], loose = [];
		try { full = new URL(url, D.baseURI).href; } catch (e) {}
		full = plain(full); path = full.split(/[?#]/)[0];
		var fonts = /^fonts\.gstatic\.com(\/|$)/i.test(full);
		open.forEach(function (i) {
			(i.urls || []).forEach(function (u) {
				var want = plain(u);
				if (full.indexOf(want) === 0) { exact.push(i.k); } else if (fonts && /^fonts\.googleapis\.com/i.test(want) || path.indexOf(want.split(/[?#]/)[0]) === 0) { loose.push(i.k); }
			});
		});
		return (exact.length ? exact : loose).filter(function (k, n, all) { return all.indexOf(k) === n; });
	}

	/* Scripts, frames, style sheets and pictures that other scripts add later */

	/** Puts the addresses of an element aside. */
	function off(el, keys, names) {
		el.setAttribute('data-snn-consent', keys.join(' '));
		names.forEach(function (n) { var v = el.getAttribute(n); if (v) { el.setAttribute('data-snn-' + n, v); el.removeAttribute(n); } });
	}
	function on(el) {
		el.removeAttribute('data-snn-consent'); el.removeAttribute('data-snn-cover');
		[].slice.call(el.attributes).forEach(function (a) { if (a.name.indexOf('data-snn-') === 0) { el.removeAttribute(a.name); el.setAttribute(a.name.slice(9), a.value); } });
	}
	function guard(node) {
		if (!node || node.nodeType !== 1 && node.nodeType !== 11) { return; }
		var list = node.querySelectorAll ? [].slice.call(node.querySelectorAll('script[src],iframe[src],img[src],link[rel~="stylesheet"][href]')) : [];
		if (/^(SCRIPT|IFRAME|IMG)$/.test(node.nodeName) || node.nodeName === 'LINK' && /stylesheet/i.test(node.rel)) { list.push(node); }
		list.forEach(function (el) {
			// snnOwn: a part of an allowed service, or a single frame the visitor opened.
			if (el.snnOwn || el.hasAttribute('data-snn-consent')) { return; }
			var keys = match(el.getAttribute(el.nodeName === 'LINK' ? 'href' : 'src'));
			if (!keys.length || keys.every(allowed)) { return; }
			if (el.nodeName === 'SCRIPT') {
				el.setAttribute('data-snn-consent', keys.join(' '));
				el.setAttribute('data-snn-type', el.getAttribute('type') || '');
				el.type = 'text/plain';
			} else {
				off(el, keys, el.nodeName === 'LINK' ? ['href'] : ['src', 'srcset']);
				if (el.nodeName === 'IFRAME' && ready && el.isConnected) { cover(el); }
			}
		});
	}
	if (!C.scan && open.some(function (i) { return i.urls; })) {
		[[Node.prototype, ['appendChild', 'insertBefore', 'replaceChild']], [Element.prototype, ['append', 'prepend', 'before', 'after', 'replaceWith']]].forEach(function (part) {
			part[1].forEach(function (name) {
				var was = part[0][name];
				if (!was) { return; }
				part[0][name] = function () { for (var i = 0; i < arguments.length; i++) { guard(arguments[i]); } return was.apply(this, arguments); };
			});
		});
		// new Image().src = '…' asks at once, without being in the page: the usual way of a tracking pixel.
		var img = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'src'), set = Element.prototype.setAttribute;
		var held = function (el, v) {
			var keys = match(String(v));
			if (!keys.length || keys.every(allowed)) { return false; }
			set.call(el, 'data-snn-consent', keys.join(' ')); set.call(el, 'data-snn-src', v);
			return true;
		};
		if (img && img.set && img.configurable) {
			Object.defineProperty(HTMLImageElement.prototype, 'src', { configurable: true, enumerable: img.enumerable, get: img.get, set: function (v) { if (!held(this, v)) { img.set.call(this, v); } } });
			HTMLImageElement.prototype.setAttribute = function (name, v) { if (String(name).toLowerCase() !== 'src' || !held(this, v)) { set.apply(this, arguments); } };
		}
		new MutationObserver(function (list) {
			list.forEach(function (m) {
				if (m.type === 'attributes') { if (m.target.nodeName === 'IFRAME') { guard(m.target); } return; }
				[].forEach.call(m.addedNodes, function (n) {
					guard(n);
					if (!ready || n.nodeType !== 1) { return; }
					(n.nodeName === 'IFRAME' ? [n] : [].slice.call(n.querySelectorAll('iframe[data-snn-src]'))).forEach(function (f) { if (f.hasAttribute('data-snn-src') && f.isConnected) { cover(f); } });
				});
			});
		}).observe(D.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['src'] });
	}

	/* Switching on */

	function copy(old) {
		var s = D.createElement('script'), type = old.getAttribute('data-snn-type');
		[].forEach.call(old.attributes, function (a) { if (a.name !== 'type' && a.name.indexOf('data-snn-') !== 0) { s.setAttribute(a.name, a.value); } });
		if (old.hasAttribute('data-snn-consent') ? type : old.type) { s.type = old.hasAttribute('data-snn-consent') ? type : old.type; }
		if (old.src && !old.hasAttribute('async')) { s.async = false; } // keeps the order of the page
		s.onload = old.onload; s.onerror = old.onerror; s.text = old.text || '';
		return s;
	}
	/** The code of a service, one part after the other: an external script is loaded before the next part runs. */
	function run(item) {
		if (ran[item.k]) { return; }
		ran[item.k] = 1;
		var box = D.createElement('div'), top = D.createDocumentFragment(), parts;
		box.innerHTML = item.code; parts = [].slice.call(box.childNodes);
		(function next() {
			var part = parts.shift(), s;
			if (!part) { return; }
			if (part.nodeName !== 'SCRIPT') { place(part); return next(); }
			s = copy(part); s.snnOwn = true;
			if (s.src && !s.hasAttribute('async') && !s.hasAttribute('defer')) { s.addEventListener('load', next); s.addEventListener('error', next); place(s); } else { place(s); next(); }
		})();
		function place(n) {
			if (!D.body) { return; } // The page is being left.
			if (item.pos === 'head') { if (n.nodeType === 1) { D.head.appendChild(n); } } else if (item.pos === 'body_top') { top.appendChild(n); D.body.insertBefore(top, D.body.firstChild); } else { D.body.appendChild(n); }
		}
	}
	function apply() {
		if (C.preview) { return; }
		C.items.forEach(function (i) { if (i.code && (i.kind === 'necessary' || allowed(i.k))) { run(i); } });
		[].forEach.call(D.querySelectorAll('[data-snn-consent]'), function (el) {
			if (!el.getAttribute('data-snn-consent').split(' ').every(allowed)) { if (el.nodeName === 'IFRAME') { cover(el); } return; }
			if (el.nodeName === 'SCRIPT') { el.parentNode.replaceChild(copy(el), el); return; }
			uncover(el);
		});
		D.dispatchEvent(new CustomEvent('snn:consent', { detail: { functional: kind('functional'), statistics: kind('statistics'), marketing: kind('marketing') } }));
	}

	/* What stands in the place of a frame that is still switched off */

	function uncover(el) {
		if (el.snnCover) { el.snnCover.remove(); el.snnCover = null; el.style.display = el.snnDisplay; }
		on(el);
	}
	/** The visitor clicked "Play": the video starts by itself. */
	function play(el) {
		var src = el.getAttribute('data-snn-src') || '';
		if (!/(youtube(-nocookie)?\.com\/embed|player\.vimeo\.com\/video)/.test(src) || /[?&]autoplay=/.test(src)) { return; }
		el.setAttribute('data-snn-src', src + (src.indexOf('?') < 0 ? '?' : '&') + 'autoplay=1');
		if (!/autoplay/.test(el.getAttribute('allow') || '')) { el.setAttribute('allow', ((el.getAttribute('allow') || '') + '; autoplay').replace(/^; /, '')); }
	}
	function cover(el) {
		if (el.snnCover) { return; }
		var T = C.text, keys = el.getAttribute('data-snn-consent').split(' ');
		var item = open.filter(function (i) { return keys.indexOf(i.k) >= 0; })[0] || {}, name = item.name || '';
		var say = function (text) { return text.replace('%s', name); };
		var make = function (tag, cls, text) { var n = D.createElement(tag); n.className = cls; n.textContent = text; if (tag === 'button') { n.type = 'button'; } return n; };
		var box = make('div', 'snn-frame-cover' + (item.cover ? ' is-' + item.cover : ''), ''), inner = make('div', 'snn-cover-in', '');
		var style = getComputedStyle(el), px = function (n) { var v = el.getAttribute(n); return v && /^\d+(px)?$/.test(v) ? parseInt(v, 10) : 0; }, width = px('width'), height = px('height') || el.offsetHeight;
		if (style.position === 'absolute') { box.style.cssText = 'position:absolute;inset:0;min-height:0'; } else {
			if (width) { box.style.maxWidth = width + 'px'; }
			if (width && height) { box.style.aspectRatio = width + '/' + height; }
			box.style.minHeight = Math.max(120, Math.min(height || 200, 200)) + 'px';
			if (!width && height) { box.style.height = Math.max(120, height) + 'px'; }
		}
		if (el.getAttribute('data-snn-cover')) { box.classList.add('has-picture'); box.style.backgroundImage = 'url("' + el.getAttribute('data-snn-cover') + '")'; }
		inner.appendChild(make('p', 'snn-cover-title', el.title || say(T.from)));
		inner.appendChild(make('p', 'snn-cover-text', T.cover || say(T.why)));
		var once = make('button', 'snn-button snn-cover-once', T[item.cover] || T.content), always = make('button', 'snn-cover-always', say(T.always));
		if (el.title) { once.setAttribute('aria-label', once.textContent + ': ' + el.title); }
		once.addEventListener('click', function () { if (C.preview) { return; } el.snnOwn = true; play(el); uncover(el); el.setAttribute('tabindex', '-1'); el.focus(); });
		always.addEventListener('click', function () {
			keys.forEach(function (k) { choice[k] = 1; });
			save(choice); tell(); api(); play(el); apply(); if (complete()) { hide(); }
		});
		inner.appendChild(once); inner.appendChild(always); box.appendChild(inner);
		el.snnDisplay = el.style.display; el.snnCover = box;
		el.parentNode.insertBefore(box, el.nextSibling);
		el.style.display = 'none';
		box.classList.toggle('is-small', box.offsetHeight > 0 && (box.offsetHeight < 190 || box.offsetWidth < 280));
	}

	/* The banner */

	function choose(pick) {
		var before = asked.filter(allowed), next = {};
		asked.forEach(function (k) { next[k] = pick(k) ? 1 : 0; });
		choice = next; save(next); count(next); tell(); api(); sweep();
		// What already runs cannot be stopped: the page starts again without it.
		if (!C.preview && before.some(function (k) { return !allowed(k); })) { location.reload(); return; }
		apply(); hide();
	}
	/** The cookies of services that are not allowed go. */
	function sweep() {
		if (C.preview) { return; }
		var names = [], keep = [], hosts = [''], parts = location.hostname.split('.');
		open.forEach(function (i) { (allowed(i.k) ? keep : names).push.apply(allowed(i.k) ? keep : names, i.cookies || []); });
		if (!kind('statistics')) { names.push('_ga', '_gid', '_gat', '_clck', '_clsk', '_hj', '_pk_'); }
		if (!kind('marketing')) { names.push('_gcl', '_fbp', '_fbc', '_uet', '_ttp'); }
		names = names.filter(function (n) { return keep.indexOf(n) < 0; });
		while (parts.length > 1) { hosts.push('.' + parts.join('.')); parts.shift(); }
		D.cookie.split('; ').forEach(function (c) {
			var name = c.split('=')[0];
			if (names.some(function (n) { return name.indexOf(n) === 0; })) { hosts.forEach(function (h) { write(name, '', 0, '/', h); }); }
		});
	}
	function all(what) { return [].slice.call(banner.querySelectorAll(what)); }
	function details(yes) {
		banner.classList.toggle('is-open', yes);
		var b = banner.querySelector('.snn-preferences');
		if (b) { b.setAttribute('aria-expanded', yes ? 'true' : 'false'); }
	}
	/** The switch of a kind follows its services: on, off, or a dash for some. */
	function follow() {
		all('.snn-kind-toggle:not(:disabled)').forEach(function (t) {
			var own = [].slice.call(t.closest('.snn-cb-kind').querySelectorAll('.snn-service-toggle')), n = own.filter(function (x) { return x.checked; }).length;
			if (own.length) { t.checked = n === own.length; t.indeterminate = n > 0 && n < own.length; }
		});
	}
	function fill() {
		all('.snn-service-toggle').forEach(function (t) { t.checked = choice[t.getAttribute('data-key')] === 1; });
		all('.snn-kind-toggle:not(:disabled)').forEach(function (t) { t.indeterminate = false; t.checked = t.getAttribute('data-keys').split(' ').every(function (k) { return choice[k] === 1; }); });
		follow();
	}
	function picked(k) {
		var t = banner.querySelector('.snn-service-toggle[data-key="' + k + '"]') || all('.snn-kind-toggle').filter(function (x) { return x.getAttribute('data-keys').split(' ').indexOf(k) >= 0; })[0];
		return t ? t.checked : k === 'notice';
	}
	function show(again) {
		if (!banner) { return; }
		fill();
		if (again) { details(open.length > 0); }
		if (D.body.firstChild !== banner) { D.body.insertBefore(banner, D.body.firstChild); } // first for the keyboard
		banner.hidden = false; if (overlay) { overlay.hidden = false; }
		link(false);
		if (again || overlay && !C.preview) { banner.focus(); }
	}
	function hide() {
		if (!banner) { return; }
		banner.hidden = true; if (overlay) { overlay.hidden = true; }
		details(false); link(true);
		if (back && back.isConnected) { back.focus(); }
		back = null;
	}
	function link(yes) {
		var l = D.getElementById('snn-cookie-link');
		if (l) { l.hidden = !yes || !!D.querySelector('.snn-cookie-change:not(#snn-cookie-link)'); }
	}
	function start() {
		ready = true;
		banner = D.getElementById('snn-cookie-banner'); overlay = D.getElementById('snn-cookie-overlay');
		api(); apply(); // first the answer, then the code that may ask for it
		W.addEventListener('load', api); // a cache plugin may load the Consent API late
		if (!banner) { return; }
		banner.addEventListener('click', function (e) {
			var b = e.target.closest('button'), is = function (c) { return b && b.classList.contains(c); };
			if (is('snn-accept')) { choose(function () { return true; }); } else if (is('snn-deny')) { choose(function () { return false; }); } else if (is('snn-save')) { choose(picked); } else if (is('snn-preferences')) {
				details(true); banner.querySelector('.snn-cb-back').focus();
			} else if (is('snn-cb-back')) { details(false); banner.querySelector('.snn-preferences').focus(); }
		});
		banner.addEventListener('change', function (e) {
			if (e.target.classList.contains('snn-kind-toggle')) {
				[].forEach.call(e.target.closest('.snn-cb-kind').querySelectorAll('.snn-service-toggle'), function (t) { t.checked = e.target.checked; });
			}
			follow();
		});
		banner.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && complete()) { hide(); }
			if (e.key !== 'Tab' || !overlay) { return; }
			var can = all('a[href],button,summary,input:not(:disabled)').filter(function (x) { return x.getClientRects().length; }), last = can[can.length - 1];
			if (e.shiftKey && (D.activeElement === can[0] || D.activeElement === banner)) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && D.activeElement === last) { e.preventDefault(); can[0].focus(); }
		});
		D.addEventListener('click', function (e) {
			var l = e.target.closest && e.target.closest('.snn-cookie-change');
			if (l) { e.preventDefault(); back = l; show(true); }
		});
		if (complete()) { link(true); } else { show(C.view === 'choose'); }
	}

	W.snnConsent = { open: function () { show(true); }, allows: kind };
	if (C.preview) { W.snnConsent.cover = function (el, type) { open[0].cover = type; el.setAttribute('data-snn-consent', open[0].k); cover(el); }; }
	tell(true);
	if (D.readyState === 'loading') { D.addEventListener('DOMContentLoaded', start); } else { start(); }
})(window, document);
