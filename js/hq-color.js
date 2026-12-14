(function () {
  'use strict';

  function normalizeHex(v) {
    v = String(v || '').trim();
    if (!v) return '';
    if (v.charAt(0) !== '#') v = '#' + v;
    if (/^#[0-9A-Fa-f]{3}$/.test(v)) {
      v = '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
    }
    return /^#[0-9A-Fa-f]{6}$/.test(v) ? v.toLowerCase() : '';
  }

  function openPicker(picker) {
    if (!picker) return;
    try {
      if (typeof picker.showPicker === 'function') {
        picker.showPicker();
        return;
      }
    } catch (err) {
      /* fall through to click */
    }
    picker.click();
  }

  function bindPair(picker) {
    var hexId = picker.getAttribute('data-sync-hex');
    var hex = hexId ? document.getElementById(hexId) : null;
    if (!hex) return;

    function paintSwatches() {
      var root = picker.closest('form') || document;
      var swatches = root.querySelectorAll('.brand-swatches span');
      if (swatches.length >= 1 && picker.id.indexOf('primary') !== -1) {
        swatches[0].style.background = picker.value;
      }
      if (swatches.length >= 3 && picker.id.indexOf('secondary') !== -1) {
        swatches[2].style.background = picker.value;
      }
    }

    picker.addEventListener('input', function () {
      hex.value = picker.value;
      paintSwatches();
      hex.dispatchEvent(new Event('input', { bubbles: true }));
    });

    function syncFromHex() {
      var v = normalizeHex(hex.value);
      if (v) {
        hex.value = v;
        picker.value = v;
      }
    }

    hex.addEventListener('change', syncFromHex);
    hex.addEventListener('blur', syncFromHex);

    hex.addEventListener('click', function () {
      openPicker(picker);
    });
    hex.addEventListener('focus', function () {
      /* keep typing possible; open only on explicit click via click handler */
    });

    document.querySelectorAll('[data-opens-color="' + picker.id + '"]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
          /* allow caret, still open console for convenience */
        }
        openPicker(picker);
      });
      el.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          /* keep Enter for form submit on text; F2 / Alt+ArrowDown open picker */
        }
        if (e.key === 'F2' || (e.altKey && e.key === 'ArrowDown')) {
          e.preventDefault();
          openPicker(picker);
        }
      });
    });
  }

  function init() {
    document.querySelectorAll('input[type="color"][data-sync-hex]').forEach(bindPair);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
