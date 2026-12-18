/**
 * Tooltip fissi per .hq-help[data-hq-help] (funzionano anche dentro dialog overflow).
 * Visibili solo mentre il puntatore è sul «?» oppure il pulsante ha focus da tastiera.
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

  function buttonFromEvent(e) {
    var t = e.target;
    if (!t) return null;
    if (t.nodeType === 3) t = t.parentElement;
    if (!t || !t.closest) return null;
    return t.closest('.hq-help[data-hq-help]');
  }

  function pointerOnButton(btn, e) {
    if (!btn || !e) return false;
    var r = btn.getBoundingClientRect();
    return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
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

  document.addEventListener('pointerover', function (e) {
    var btn = buttonFromEvent(e);
    if (!btn) return;
    show(btn);
  });
  document.addEventListener('pointerout', function (e) {
    var btn = buttonFromEvent(e);
    if (!btn || active !== btn) return;
    var to = e.relatedTarget;
    if (to && to.nodeType === 3) to = to.parentElement;
    if (to && btn.contains(to)) return;
    if (!pointerOnButton(btn, e)) hide();
  });
  document.addEventListener('pointermove', function (e) {
    if (!active) return;
    if (!pointerOnButton(active, e)) hide();
  });
  document.addEventListener('focusin', function (e) {
    var btn = buttonFromEvent(e);
    if (btn && btn.matches(':focus-visible')) show(btn);
  });
  document.addEventListener('focusout', function (e) {
    var btn = buttonFromEvent(e);
    if (btn && active === btn) hide();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') hide();
  });
  window.addEventListener('scroll', function () {
    if (!active) return;
    if (!active.matches(':hover') && !active.matches(':focus-visible')) {
      hide();
      return;
    }
    place(active);
  }, true);
  window.addEventListener('resize', hide);
})();
