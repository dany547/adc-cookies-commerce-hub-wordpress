/**
 * Adcelerum Commerce Hub — bundle box variation sync.
 *
 * The box follows the variation chosen in WooCommerce's own variations form: when the
 * main product is variable the card starts disabled and only enables its own CTA once a
 * purchasable variation is selected. Every box carries its own price map (printed by the
 * server in data-adc-variations), so two boxes on the same page can share one variations
 * form without interfering. Vanilla JS, no jQuery, no other behaviour.
 */
(function () {
	'use strict';

	var BOXES = '[data-adc-bundle][data-main-variable="1"]';

	/** Parse the per-box variation map, tolerating missing or corrupt JSON. */
	function readMap(box) {
		var raw = box.getAttribute('data-adc-variations');
		if (!raw) {
			return {};
		}

		try {
			var parsed = JSON.parse(raw);
			return parsed && typeof parsed === 'object' ? parsed : {};
		} catch (error) {
			return {};
		}
	}

	/** Toggle a possibly absent element's `hidden` attribute. */
	function show(element, visible) {
		if (!element) {
			return;
		}
		if (visible) {
			element.removeAttribute('hidden');
		} else {
			element.setAttribute('hidden', 'hidden');
		}
	}

	/** The variations form this box belongs to (theme markup varies, so fall back to the page). */
	function variationForm(box) {
		var scope = box.closest('.product, .summary, .entry-summary, .product-details');
		if (scope) {
			var local = scope.querySelector('form.variations_form');
			if (local) {
				return local;
			}
		}

		return document.querySelector('form.variations_form');
	}

	/** Wire one box to the shared variations form. */
	function init(box) {
		var form = variationForm(box);
		if (!form) {
			return;
		}

		var field = form.querySelector('input[name="variation_id"]');
		var ownForm = box.querySelector('form');
		var ownField = ownForm ? ownForm.querySelector('input[name="variation_id"]') : null;
		if (!field || !ownField) {
			return;
		}

		var cta = box.querySelector('[data-adc-cta]');
		var thumb = box.querySelector('[data-adc-thumb]');
		var math = box.querySelector('[data-adc-math]');
		var totalWas = box.querySelector('[data-adc-total-was]');
		var totalNow = box.querySelector('[data-adc-total-now]');
		var save = box.querySelector('[data-adc-save]');
		var hint = box.querySelector('[data-adc-hint]');
		var saveLabel = save ? save.getAttribute('data-adc-save-label') || '' : '';
		var map = readMap(box);

		var initial = {
			thumb: thumb ? thumb.innerHTML : '',
			was: totalWas ? totalWas.innerHTML : '',
			now: totalNow ? totalNow.innerHTML : '',
			save: save ? save.innerHTML : ''
		};

		/** Back to "choose a variation": hidden math, disabled CTA, visible hint. */
		function reset() {
			ownField.value = '0';
			if (thumb) {
				thumb.innerHTML = initial.thumb;
			}
			if (totalWas) {
				totalWas.innerHTML = initial.was;
			}
			if (totalNow) {
				totalNow.innerHTML = initial.now;
			}
			if (save) {
				save.innerHTML = initial.save;
			}
			show(math, false);
			show(save, false);
			show(hint, true);
			if (cta) {
				cta.disabled = true;
			}
		}

		/** Apply the price map of one variation, or reset when it is not purchasable. */
		function apply(value) {
			var id = String(parseInt(value, 10) || 0);
			var entry = id !== '0' && Object.prototype.hasOwnProperty.call(map, id) ? map[id] : null;

			if (!entry) {
				reset();
				return;
			}

			ownField.value = id;
			if (thumb && entry.image) {
				thumb.innerHTML = entry.image;
			}
			if (totalWas && entry.total_html) {
				totalWas.innerHTML = entry.total_html;
			}
			if (totalNow && entry.total_now_html) {
				totalNow.innerHTML = entry.total_now_html;
			}
			if (save && entry.save_html) {
				save.innerHTML = (saveLabel ? saveLabel + ' ' : '') + entry.save_html;
			}
			show(math, true);
			show(save, true);
			show(hint, false);
			if (cta) {
				cta.disabled = false;
			}
		}

		function sync() {
			apply(field.value);
		}

		// WooCommerce updates the hidden input after its own change handler, so let the
		// event settle before reading it.
		form.addEventListener(
			'change',
			function () {
				window.setTimeout(sync, 0);
			},
			false
		);
		field.addEventListener('input', sync, false);

		if (typeof window.MutationObserver === 'function') {
			var observer = new window.MutationObserver(sync);
			observer.observe(field, { attributes: true, attributeFilter: ['value'] });
		}

		// URL-preselected variations are already in the field at this point.
		sync();
	}

	function start() {
		var boxes = document.querySelectorAll(BOXES);
		for (var i = 0; i < boxes.length; i++) {
			init(boxes[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start, false);
	} else {
		start();
	}
})();
