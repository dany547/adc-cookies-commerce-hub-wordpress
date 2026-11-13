/**
 * Adcelerum Commerce Hub — mass campaign presentation runtime.
 *
 * Two independent, self-contained behaviours, both fed by the single
 * window.ADC_OFFERS_PROMO object printed by ADC_Offers_Promotions:
 *
 * 1. Sale badge fallback. Themes that never run woocommerce_sale_flash (typical
 *    for page-builder product pages) get the configured image badge appended to
 *    the native WooCommerce gallery of the product being viewed. The script is
 *    product-specific (body class postid-<id>), never modifies or replaces
 *    .onsale / .sale-wrapper markup, and never touches listing badges.
 *
 * 2. Anonymous aggregate banner click counter. One POST per linked banner click
 *    to the plugin's own REST route. Navigation is never blocked: no
 *    preventDefault, no await, failures are swallowed.
 *
 * No cookies, no identifiers, no third-party endpoints.
 */
(function () {
	'use strict';

	var cfg = window.ADC_OFFERS_PROMO;
	if (!cfg || typeof cfg !== 'object') {
		return;
	}

	var SLOTS = ['header', 'homepage', 'sidebar', 'footer'];
	var MIN_WIDTH = 24;
	var MAX_WIDTH = 400;
	var MAX_OFFSET = 200;
	var CORNER = /^(top|bottom)-(left|right)$/;

	function isHttpUrl(value) {
		return typeof value === 'string' && (value.indexOf('https://') === 0 || value.indexOf('http://') === 0);
	}

	function boundedInt(value, min, max, fallback) {
		var number = parseInt(value, 10);
		if (isNaN(number) || number < min || number > max) {
			return fallback;
		}
		return number;
	}

	function normalizeSlots(list) {
		var slots = [];
		if (Object.prototype.toString.call(list) === '[object Array]') {
			for (var i = 0; i < list.length; i++) {
				if (typeof list[i] === 'string' && SLOTS.indexOf(list[i]) !== -1 && slots.indexOf(list[i]) === -1) {
					slots.push(list[i]);
				}
			}
		}
		return slots.length ? slots : SLOTS.slice();
	}

	/* ── 1. Sale badge fallback ─────────────────────────────────────────── */

	function badgeConfig() {
		var badge = cfg.badge;
		if (!badge || typeof badge !== 'object' || !isHttpUrl(badge.url)) {
			return null;
		}
		var productId = parseInt(badge.productId, 10);
		if (isNaN(productId) || productId <= 0) {
			return null;
		}
		return {
			url: badge.url,
			width: boundedInt(badge.width, MIN_WIDTH, MAX_WIDTH, 100),
			alt: typeof badge.alt === 'string' ? badge.alt : '',
			position: typeof badge.position === 'string' && CORNER.test(badge.position) ? badge.position : 'theme',
			offsetX: boundedInt(badge.offsetX, 0, MAX_OFFSET, 8),
			offsetY: boundedInt(badge.offsetY, 0, MAX_OFFSET, 8),
			productId: productId
		};
	}

	/** The badge may only appear on the page of the product it was printed for. */
	function isOwnProductPage(badge) {
		if (!document.body || !document.body.classList) {
			return false;
		}
		return document.body.classList.contains('single-product')
			&& document.body.classList.contains('postid-' + badge.productId);
	}

	function buildBadge(badge) {
		var wrapper = document.createElement('span');
		wrapper.className = 'adc-offers-sale-badge';
		wrapper.setAttribute('data-adc-offers-badge', String(badge.width));
		wrapper.setAttribute('data-adc-offers-position', badge.position);
		wrapper.style.cssText = 'display:inline-block;vertical-align:middle;width:' + badge.width + 'px;'
			+ 'max-width:100%;height:auto;margin:0;padding:0;border:0;border-radius:0;background:none;'
			+ 'box-shadow:none;line-height:normal;text-indent:0;color:inherit;';

		var img = document.createElement('img');
		img.src = badge.url;
		img.alt = badge.alt;
		img.width = badge.width;
		img.decoding = 'async';
		img.loading = 'lazy';
		img.style.cssText = 'display:block;width:100%;height:auto;border-radius:0;box-shadow:none;border:0;';
		wrapper.appendChild(img);

		return wrapper;
	}

	function pinBadge(node, badge) {
		var corner = badge.position === 'theme' ? 'top-left' : badge.position;
		var edges = corner.split('-');
		node.style.setProperty('position', 'absolute', 'important');
		node.style.setProperty('top', 'auto', 'important');
		node.style.setProperty('bottom', 'auto', 'important');
		node.style.setProperty('left', 'auto', 'important');
		node.style.setProperty('right', 'auto', 'important');
		node.style.setProperty(edges[0], badge.offsetY + 'px', 'important');
		node.style.setProperty(edges[1], badge.offsetX + 'px', 'important');
		node.style.setProperty('margin', '0', 'important');
		node.style.setProperty('z-index', '2', 'important');
		node.style.setProperty('pointer-events', 'none', 'important');
	}

	function insertGalleryBadge() {
		var badge = badgeConfig();
		if (!badge || !isOwnProductPage(badge)) {
			return;
		}
		var gallery = document.querySelector('.woocommerce-product-gallery');
		if (!gallery) {
			return;
		}
		// Any existing badge — ours, the theme's or a manual-sale flash — wins.
		if (gallery.querySelector('.adc-offers-sale-badge, .sale-wrapper, .onsale')) {
			return;
		}
		var node = buildBadge(badge);
		pinBadge(node, badge);
		gallery.style.setProperty('position', 'relative');
		gallery.appendChild(node);
	}

	/* ── 2. Anonymous aggregate banner click counter ────────────────────── */

	var tracking = (function () {
		var config = cfg.tracking;
		if (!config || typeof config !== 'object') {
			return null;
		}
		if (typeof config.endpoint !== 'string' || typeof config.nonce !== 'string' || config.nonce === '') {
			return null;
		}
		var endpoint;
		try {
			endpoint = new URL(config.endpoint, window.location.href);
		} catch (ignore) {
			return null;
		}
		// Never forward the nonce to another origin if a page script edits config.
		if (endpoint.origin !== window.location.origin) {
			return null;
		}
		return { url: endpoint.toString(), nonce: config.nonce, slots: normalizeSlots(config.slots) };
	}());

	function recordClick(slot) {
		if (!tracking || tracking.slots.indexOf(slot) === -1) {
			return;
		}
		var body = new URLSearchParams();
		body.set('slot', slot);
		body.set('nonce', tracking.nonce);
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(tracking.url, body)) {
				return;
			}
		} catch (ignore) {
			/* Fall through to fetch. */
		}
		try {
			if (window.fetch) {
				window.fetch(tracking.url, {
					method: 'POST',
					body: body,
					credentials: 'same-origin',
					keepalive: true,
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
				}).catch(function () {
					/* A counter failure must never surface to the visitor. */
				});
			}
		} catch (ignore) {
			/* Navigation continues regardless. */
		}
	}

	function onClick(event) {
		if (event.defaultPrevented) {
			return;
		}
		if (event.type === 'click' && typeof event.button === 'number' && event.button !== 0) {
			return;
		}
		if (event.type === 'auxclick' && event.button !== 1) {
			return;
		}
		var node = event.target;
		if (!node || typeof node.closest !== 'function') {
			return;
		}
		var link = node.closest('a.adc-offers-banner__link[data-adc-offers-banner]');
		if (!link) {
			return;
		}
		recordClick(link.getAttribute('data-adc-offers-banner') || '');
	}

	function start() {
		insertGalleryBadge();
		if (tracking) {
			document.addEventListener('click', onClick, true);
			document.addEventListener('auxclick', onClick, true);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
}());
