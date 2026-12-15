/**
 * Tooltip fissi per .hq-help[data-hq-help] (funzionano anche dentro dialog overflow).
 */
(function () {
  'use strict';
  var tip = null;
  var active = null;

  function ensureTip() {
    if (tip) return tip;
    tip = document.createElement('div');
    tip.className = 'hq-help-floating';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    document.body.appendChild(tip);
    return tip;
  }

  function hide() {
    if (!tip) return;
    tip.hidden = true;
    tip.textContent = '';
    active = null;
  }

  function show(btn) {
    var text = (btn.getAttribute('data-hq-help') || '').trim();
    if (!text) return;
    var el = ensureTip();
    el.textContent = text;
    el.hidden = false;
    active = btn;
    place(btn);
  }

  function place(btn) {
    if (!tip || tip.hidden) return;
    var r = btn.getBoundingClientRect();
    var tw = tip.offsetWidth;
    var th = tip.offsetHeight;
    var left = r.left + r.width / 2 - tw / 2;
    var top = r.top - th - 8;
    if (top < 8) {
      top = r.bottom + 8;
    }
    if (left < 8) left = 8;
    if (left + tw > window.innerWidth - 8) {
      left = window.innerWidth - tw - 8;
    }
    tip.style.left = Math.round(left) + 'px';
    tip.style.top = Math.round(top) + 'px';
  }

  document.addEventListener('mouseover', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.hq-help[data-hq-help]') : null;
    if (!btn) return;
    show(btn);
  });
  document.addEventListener('mouseout', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.hq-help[data-hq-help]') : null;
    if (!btn) return;
    var to = e.relatedTarget;
    if (to && btn.contains(to)) return;
    if (active === btn) hide();
  });
  document.addEventListener('focusin', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.hq-help[data-hq-help]') : null;
    if (btn) show(btn);
  });
  document.addEventListener('focusout', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.hq-help[data-hq-help]') : null;
    if (btn && active === btn) hide();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') hide();
  });
  window.addEventListener('scroll', function () {
    if (active) place(active);
  }, true);
  window.addEventListener('resize', hide);
})();
