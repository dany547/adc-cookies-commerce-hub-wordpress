/* Adcelerum Commerce Hub — Offers tab: native WordPress media picker.
 *
 * Drives the image controls rendered by
 * includes/admin/class-adc-admin-tab-offers.php (sale badge + four banner
 * slots). Vanilla JS: the only external API is `wp.media`, provided by the
 * `media-editor` dependency the module enqueues for this tab.
 *
 * Behaviour:
 * - clicking "Selectează imaginea" opens wp.media restricted to raster mime
 *   types; SVG and other vectors are rejected on the client as well, because
 *   the PHP sanitizer only accepts published JPEG/PNG/GIF/WebP attachments;
 * - the attachment id goes into the hidden input (so no field is added to the
 *   form markup by JS) and the thumbnail is rendered into the preview span;
 * - "Elimină imaginea" resets the input to 0 and hides the preview;
 * - every change is announced through the role="status" element next to the
 *   buttons, and the buttons stay disabled with an explanation when the media
 *   library is unavailable (no-JS / blocked script).
 *
 * No jQuery, no new CSS: the markup only uses core classes such as `button`.
 */
(function () {
  'use strict';

  var ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
  var I18N = window.adcOffersMediaI18n || {};
  var FRAME_TITLE = I18N.title || '';
  var FRAME_BUTTON = I18N.button || '';

  var controls = document.querySelectorAll('[data-adc-offers-media]');
  if (!controls.length) {
    return;
  }

  var mediaAvailable = Boolean(window.wp && typeof window.wp.media === 'function');

  function setStatus(element, message) {
    if (element) {
      element.textContent = message || '';
    }
  }

  function notifyChange(input) {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function previewUrl(attachment) {
    var sizes = attachment.sizes || {};
    if (sizes.medium && sizes.medium.url) {
      return sizes.medium.url;
    }
    if (sizes.thumbnail && sizes.thumbnail.url) {
      return sizes.thumbnail.url;
    }
    return attachment.url || '';
  }

  function openFrame(control) {
    var input = control.querySelector('[data-adc-offers-media-input]');
    var preview = control.querySelector('[data-adc-offers-media-preview]');
    var clear = control.querySelector('[data-adc-offers-media-clear]');
    var status = control.querySelector('[data-adc-offers-media-status]');
    if (!input) {
      return;
    }

    var frame = window.wp.media({
      title: FRAME_TITLE,
      button: { text: FRAME_BUTTON },
      library: { type: ALLOWED_MIME },
      multiple: false
    });

    frame.on('select', function () {
      var selection = frame.state().get('selection');
      var attachment = selection && selection.first ? selection.first() : null;
      if (!attachment) {
        return;
      }

      var data = attachment.toJSON ? attachment.toJSON() : attachment;
      var mime = String(data.mime || data.type || '').toLowerCase();

      if (ALLOWED_MIME.indexOf(mime) === -1) {
        setStatus(status, 'Sunt acceptate doar imagini JPG, PNG, GIF sau WebP.');
        return;
      }

      input.value = String(data.id || 0);
      notifyChange(input);
      setStatus(status, 'Imagine selectată: ' + (data.filename || data.title || ''));

      if (preview) {
        var url = previewUrl(data);
        preview.textContent = '';
        if (!url) {
          preview.hidden = true;
        } else {
          var image = document.createElement('img');
          image.src = url;
          image.alt = '';
          image.loading = 'lazy';
          image.style.maxWidth = '120px';
          image.style.height = 'auto';
          preview.appendChild(image);
          preview.hidden = false;
        }
      }

      if (clear) {
        clear.hidden = false;
      }
    });

    frame.open();
  }

  Array.prototype.forEach.call(controls, function (control) {
    var input = control.querySelector('[data-adc-offers-media-input]');
    var preview = control.querySelector('[data-adc-offers-media-preview]');
    var select = control.querySelector('[data-adc-offers-media-select]');
    var clear = control.querySelector('[data-adc-offers-media-clear]');
    var status = control.querySelector('[data-adc-offers-media-status]');

    if (!input || !select) {
      return;
    }

    /* The hidden input always carries the numeric attachment id. */
    input.addEventListener('change', function () {
      var value = parseInt(input.value, 10);
      if (!(value > 0) && preview) {
        preview.textContent = '';
        preview.hidden = true;
        if (clear) {
          clear.hidden = true;
        }
      }
    });

    if (!mediaAvailable) {
      select.disabled = true;
      if (clear) {
        clear.disabled = true;
      }
      setStatus(status, 'Biblioteca media nu este disponibilă; reîncarcă pagina.');
      return;
    }

    select.addEventListener('click', function () {
      openFrame(control);
    });

    if (clear) {
      clear.addEventListener('click', function () {
        input.value = '0';
        notifyChange(input);
        if (preview) {
          preview.textContent = '';
          preview.hidden = true;
        }
        clear.hidden = true;
        setStatus(status, 'Imaginea a fost eliminată. Salvează setările pentru a păstra modificarea.');
      });
    }
  });
})();
