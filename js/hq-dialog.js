(function () {
  'use strict';

  var FOCUSABLE =
    'a[href], button:not([disabled]):not(.hq-help), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
  var mqNarrow = window.matchMedia('(max-width: 720px)');
  var active = null;
  var lastTrigger = null;
  var dragState = null;

  function qs(sel, root) {
    return (root || document).querySelector(sel);
  }

  function qsa(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }

  function panel(overlay) {
    return qs('.hq-glass-dialog', overlay);
  }

  function focusables(overlay) {
    var p = panel(overlay);
    if (!p) return [];
    return qsa(FOCUSABLE, p).filter(function (el) {
      return el.offsetParent !== null || el === document.activeElement;
    });
  }

  function setOpen(overlay, open) {
    if (!overlay) return;
    if (open) {
      overlay.hidden = false;
      overlay.setAttribute('aria-hidden', 'false');
      document.body.classList.add('hq-glass-open');
      requestAnimationFrame(function () {
        overlay.classList.add('is-open');
      });
    } else {
      overlay.classList.remove('is-open');
      overlay.setAttribute('aria-hidden', 'true');
      var p = panel(overlay);
      if (p) {
        resetPanelPosition(p);
      }
      window.setTimeout(function () {
        if (!overlay.classList.contains('is-open')) {
          overlay.hidden = true;
          if (!qs('.hq-glass-overlay.is-open')) {
            document.body.classList.remove('hq-glass-open');
          }
        }
      }, 280);
    }
  }

  function openDialog(overlay, trigger) {
    if (!overlay) return;
    if (active && active !== overlay) {
      closeDialog(active, false);
    }
    lastTrigger = trigger || lastTrigger;
    active = overlay;
    setOpen(overlay, true);
    window.setTimeout(function () {
      var nodes = focusables(overlay);
      // Evita autofocus su radio/checkbox (outline ellittico sul primo "Ospite" ecc.)
      var prefer = qs(
        'input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="file"]), select, textarea, button.btn-primary',
        panel(overlay)
      );
      var fallback = nodes.find(function (el) {
        var t = (el.type || '').toLowerCase();
        return t !== 'radio' && t !== 'checkbox' && t !== 'file';
      });
      (prefer || fallback || qs('[data-hq-dialog-close]', overlay) || panel(overlay)).focus();
    }, 30);
  }

  function closeDialog(overlay, restoreFocus) {
    if (!overlay) return;
    setOpen(overlay, false);
    if (active === overlay) active = null;
    if (restoreFocus !== false && lastTrigger && typeof lastTrigger.focus === 'function') {
      lastTrigger.focus();
    }
  }

  function onKeydown(e) {
    if (!active) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      closeDialog(active);
      return;
    }
    if (e.key !== 'Tab') return;
    var nodes = focusables(active);
    if (!nodes.length) {
      e.preventDefault();
      return;
    }
    var first = nodes[0];
    var last = nodes[nodes.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  }

  function canDrag() {
    return !mqNarrow.matches;
  }

  function resetPanelPosition(p) {
    if (!p) return;
    p.style.position = '';
    p.style.left = '';
    p.style.top = '';
    p.style.width = '';
    p.style.margin = '';
    p.style.transform = '';
    p.classList.remove('is-dragging', 'is-placed');
  }

  /** Pin panel to viewport coords so left/top are absolute (not relative to flex center). */
  function pinPanel(p) {
    var rect = p.getBoundingClientRect();
    p.style.position = 'fixed';
    p.style.left = rect.left + 'px';
    p.style.top = rect.top + 'px';
    p.style.width = rect.width + 'px';
    p.style.margin = '0';
    p.style.transform = 'none';
    p.classList.add('is-placed');
    return rect;
  }

  function startDrag(e, overlay) {
    if (!canDrag()) return;
    if (e.button != null && e.button !== 0) return;
    var handle = e.target.closest('[data-hq-dialog-drag]');
    if (!handle || handle.closest('[data-hq-dialog-close]')) return;
    var p = panel(overlay);
    if (!p) return;
    var rect = pinPanel(p);
    var point = e.touches ? e.touches[0] : e;
    dragState = {
      overlay: overlay,
      panel: p,
      dx: point.clientX - rect.left,
      dy: point.clientY - rect.top,
    };
    p.classList.add('is-dragging');
    e.preventDefault();
  }

  function moveDrag(e) {
    if (!dragState) return;
    var point = e.touches ? e.touches[0] : e;
    var p = dragState.panel;
    var w = p.offsetWidth;
    var h = p.offsetHeight;
    var maxX = Math.max(8, window.innerWidth - w - 8);
    var maxY = Math.max(8, window.innerHeight - h - 8);
    var x = Math.min(maxX, Math.max(8, point.clientX - dragState.dx));
    var y = Math.min(maxY, Math.max(8, point.clientY - dragState.dy));
    p.style.left = x + 'px';
    p.style.top = y + 'px';
    if (e.cancelable) e.preventDefault();
  }

  function endDrag() {
    if (!dragState) return;
    dragState.panel.classList.remove('is-dragging');
    dragState = null;
  }

  function bindOverlay(overlay) {
    // Non chiudere al click sullo sfondo: evita uscite involontarie mentre si compila.
    // Chiusura solo con X / Annulla / Esc (o data-hq-dialog-close).
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) {
        e.preventDefault();
      }
    });
    qsa('[data-hq-dialog-close]', overlay).forEach(function (btn) {
      btn.addEventListener('click', function () {
        closeDialog(overlay);
      });
    });
    var head = qs('[data-hq-dialog-drag]', overlay);
    if (head) {
      head.addEventListener('mousedown', function (e) {
        startDrag(e, overlay);
      });
      head.addEventListener('touchstart', function (e) {
        startDrag(e, overlay);
      }, { passive: false });
    }
  }

  function init() {
    qsa('[data-hq-dialog]').forEach(bindOverlay);

    qsa('[data-hq-dialog-open]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-hq-dialog-open');
        openDialog(document.getElementById(id), btn);
      });
    });

    document.addEventListener('keydown', onKeydown);
    document.addEventListener('mousemove', moveDrag);
    document.addEventListener('mouseup', endDrag);
    document.addEventListener('touchmove', moveDrag, { passive: false });
    document.addEventListener('touchend', endDrag);

    var params = new URLSearchParams(window.location.search);
    var edit = params.get('edit');
    var isNew = params.get('new') === '1';
    var force = qs('[data-hq-dialog][data-hq-dialog-open-on-load]');
    var target = force
      || (edit && edit !== '0' ? qs('[data-hq-dialog]') : null)
      || (isNew ? qs('[data-hq-dialog]') : null);
    if (target) {
      openDialog(target, qs('[data-hq-dialog-open="' + target.id + '"]') || qs('a[href*="new=1"]') || qs('[data-hq-dialog-open]'));
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
