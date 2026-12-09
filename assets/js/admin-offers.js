/* Adcelerum Commerce Hub — Offers tab: one-click engine switch.
 *
 * The engine views (Reduceri la cantitate, Campanie, Pachete) carry a master
 * switch rendered by ADC_Admin_UI::switch_control() with
 * `data-adc-offer-toggle="1"`. Flipping it submits the tab form immediately, so
 * an offer can be turned on or off without scrolling to the save bar.
 *
 * The switch posts the same `enabled` field the normal save button posts, so
 * the PHP save pipeline and the partial-write sanitizer are unchanged. Without
 * JS the switch is still a plain checkbox and "Salvează setările" works.
 *
 * Vanilla JS, no dependencies.
 */
(function () {
  'use strict';

  var toggles = document.querySelectorAll('[data-adc-offer-toggle]');
  if (!toggles.length) {
    return;
  }

  function submitForm(form) {
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
      return;
    }
    form.submit();
  }

  Array.prototype.forEach.call(toggles, function (toggle) {
    toggle.addEventListener('change', function () {
      var form = toggle.form;
      if (!form) {
        return;
      }

      form.setAttribute('aria-busy', 'true');
      submitForm(form);

      // Disable only once the form data has been captured: a disabled checkbox
      // is not submitted, and this switch carries the engine's `enabled` field.
      toggle.disabled = true;

      // Recover when the request never leaves the page (blocked submit, failed
      // constraint validation, or a history restore).
      window.setTimeout(function () {
        toggle.disabled = false;
        form.removeAttribute('aria-busy');
      }, 5000);
    });
  });
})();
