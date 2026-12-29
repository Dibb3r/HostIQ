(function () {
    'use strict';

    var fab = document.querySelector('.emergency-fab[data-emergency-url]');
    if (!fab) return;

    var holdMs = parseInt(fab.getAttribute('data-emergency-hold') || '3000', 10);
    if (!holdMs || holdMs < 500) holdMs = 3000;
    var url = fab.getAttribute('data-emergency-url') || '';
    if (!url) return;

    var progressEl = fab.querySelector('.emergency-fab-progress');
    var holdTimer = null;
    var holdStarted = 0;
    var rafId = 0;
    var pointerId = null;
    var overlay = null;

    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function clearHoldVisual() {
        fab.classList.remove('is-holding');
        if (progressEl) {
            progressEl.style.setProperty('--hold-p', '0');
        }
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = 0;
        }
    }

    function stopHold() {
        if (holdTimer) {
            clearTimeout(holdTimer);
            holdTimer = null;
        }
        holdStarted = 0;
        pointerId = null;
        clearHoldVisual();
    }

    function tickProgress() {
        if (!holdStarted) return;
        var p = Math.min(1, (Date.now() - holdStarted) / holdMs);
        if (progressEl) {
            progressEl.style.setProperty('--hold-p', String(p));
        }
        if (p < 1) {
            rafId = requestAnimationFrame(tickProgress);
        }
    }

    function goEmergency() {
        window.location.assign(url);
    }

    function closeConfirm() {
        if (!overlay) return;
        document.removeEventListener('keydown', onConfirmKey, true);
        overlay.remove();
        overlay = null;
        fab.focus();
    }

    function onConfirmKey(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeConfirm();
        }
    }

    function t(key, fallback) {
        var map = window.HQ_I18N || {};
        return map[key] || fallback || key;
    }

    function openConfirm() {
        if (overlay) return;
        overlay = document.createElement('div');
        overlay.className = 'emergency-confirm-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'emergency-confirm-title');
        overlay.innerHTML =
            '<div class="emergency-confirm-panel">' +
            '<p class="emergency-confirm-kicker">' + t('emKicker', 'Emergenza') + '</p>' +
            '<h2 id="emergency-confirm-title">' + t('emTitle', 'Attenzione, attivazione del piano di sicurezza') + '</h2>' +
            '<p class="emergency-confirm-text">' + t('emText', 'Sei sicuro di proseguire?') + '</p>' +
            '<div class="emergency-confirm-actions">' +
            '<button type="button" class="btn emergency-confirm-cancel">' + t('emCancel', 'Annulla') + '</button>' +
            '<button type="button" class="btn btn-danger emergency-confirm-go">' + t('emGo', 'Prosegui') + '</button>' +
            '</div>' +
            '</div>';
        document.body.appendChild(overlay);

        var cancelBtn = overlay.querySelector('.emergency-confirm-cancel');
        var goBtn = overlay.querySelector('.emergency-confirm-go');
        cancelBtn.addEventListener('click', function () {
            closeConfirm();
        });
        goBtn.addEventListener('click', function () {
            closeConfirm();
            goEmergency();
        });
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeConfirm();
            }
        });
        document.addEventListener('keydown', onConfirmKey, true);
        cancelBtn.focus();
    }

    function startHold(event) {
        if (overlay) return;
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        event.preventDefault();
        stopHold();
        pointerId = event.pointerId;
        try {
            fab.setPointerCapture(pointerId);
        } catch (err) {
            /* ignore */
        }
        holdStarted = Date.now();
        fab.classList.add('is-holding');
        if (progressEl) {
            progressEl.style.setProperty('--hold-p', prefersReducedMotion() ? '1' : '0');
        }
        if (!prefersReducedMotion()) {
            rafId = requestAnimationFrame(tickProgress);
        }
        holdTimer = setTimeout(function () {
            holdTimer = null;
            stopHold();
            openConfirm();
        }, holdMs);
    }

    function endHold(event) {
        if (pointerId !== null && event.pointerId !== pointerId) return;
        stopHold();
    }

    fab.addEventListener('pointerdown', startHold);
    fab.addEventListener('pointerup', endHold);
    fab.addEventListener('pointercancel', endHold);
    fab.addEventListener('pointerleave', function (event) {
        if (pointerId !== null && event.pointerId === pointerId) {
            stopHold();
        }
    });
    fab.addEventListener('click', function (event) {
        // Tap breve: nessun effetto (hold gestisce tutto).
        event.preventDefault();
        event.stopPropagation();
    });
    fab.addEventListener('contextmenu', function (event) {
        event.preventDefault();
    });
})();
