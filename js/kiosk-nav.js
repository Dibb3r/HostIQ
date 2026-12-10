(function () {
    'use strict';

    var busy = false;

    function absUrl(url) {
        try {
            return new URL(url, window.location.href).href;
        } catch (error) {
            return url;
        }
    }

    function canSoftHere() {
        return document.body.classList.contains('is-stage')
            && !!document.querySelector('.welcome-media')
            && !!document.querySelector('.welcome-center');
    }

    function targetAllowsSoft(url) {
        var path = '';
        try {
            path = new URL(url, window.location.href).pathname;
        } catch (error) {
            return false;
        }
        return path.indexOf('/kiosk/emergenza.php') === -1;
    }

    function activateScripts(root) {
        var list = root.querySelectorAll('script');
        Array.prototype.forEach.call(list, function (old) {
            var neu = document.createElement('script');
            Array.prototype.forEach.call(old.attributes || [], function (attr) {
                neu.setAttribute(attr.name, attr.value);
            });
            if (!old.src) {
                neu.textContent = old.textContent;
            }
            neu.setAttribute('data-kiosk-page-script', '1');
            old.replaceWith(neu);
        });
    }

    function clearPageScripts() {
        document.querySelectorAll('[data-kiosk-page-script]').forEach(function (node) {
            node.remove();
        });
    }

    function keepVideoAlive() {
        var video = document.querySelector('.welcome-video');
        if (!video) return;
        if (video.paused) {
            var play = video.play();
            if (play && typeof play.catch === 'function') {
                play.catch(function () { /* autoplay policy */ });
            }
        }
    }

    function injectExternalScripts(doc) {
        var main = doc.querySelector('main');
        if (!main) return;
        var host = document.querySelector('main') || document.body;
        Array.prototype.forEach.call(main.children, function (node) {
            if (node.tagName !== 'SCRIPT') return;
            var src = node.getAttribute('src') || '';
            if (src.indexOf('kiosk-nav.js') !== -1) return;
            var neu = document.createElement('script');
            Array.prototype.forEach.call(node.attributes || [], function (attr) {
                neu.setAttribute(attr.name, attr.value);
            });
            if (!node.src) {
                neu.textContent = node.textContent;
            }
            neu.setAttribute('data-kiosk-page-script', '1');
            host.appendChild(neu);
        });
    }

    function softGo(url, push) {
        if (busy) return;
        busy = true;
        document.dispatchEvent(new CustomEvent('kiosk:beforeview'));
        clearPageScripts();

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'AccKioskSoftNav' },
        })
            .then(function (response) {
                return response.text().then(function (html) {
                    return { ok: response.ok, url: response.url, html: html };
                });
            })
            .then(function (result) {
                var doc = new DOMParser().parseFromString(result.html, 'text/html');
                var nextCenter = doc.querySelector('.welcome-center');
                var curCenter = document.querySelector('.welcome-center');
                var nextMedia = doc.querySelector('.welcome-media');

                if (!result.ok || !nextCenter || !curCenter || !nextMedia || !canSoftHere()) {
                    window.location.assign(url);
                    return;
                }

                curCenter.innerHTML = nextCenter.innerHTML;
                activateScripts(curCenter);
                injectExternalScripts(doc);

                var stage = document.querySelector('.welcome-stage');
                var nextStage = doc.querySelector('.welcome-stage');
                if (stage && nextStage) {
                    var label = nextStage.getAttribute('aria-label');
                    if (label) stage.setAttribute('aria-label', label);
                }
                if (doc.title) document.title = doc.title;

                if (push !== false) {
                    history.pushState({ kioskSoft: 1 }, '', result.url || url);
                }

                keepVideoAlive();
                document.dispatchEvent(new CustomEvent('kiosk:view', { detail: { url: result.url || url } }));
            })
            .catch(function () {
                window.location.assign(url);
            })
            .finally(function () {
                busy = false;
            });
    }

    function go(url) {
        if (!url) return;
        url = absUrl(url);
        if (canSoftHere() && targetAllowsSoft(url)) {
            softGo(url, true);
            return;
        }
        window.location.assign(url);
    }

    document.addEventListener('click', function (event) {
        var el = event.target.closest('[data-kiosk-nav]');
        if (!el) return;
        event.preventDefault();
        go(el.getAttribute('data-kiosk-nav'));
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        var el = event.target.closest('[data-kiosk-nav]');
        if (!el || el.tagName === 'BUTTON') return;
        event.preventDefault();
        go(el.getAttribute('data-kiosk-nav'));
    });

    window.addEventListener('popstate', function () {
        if (canSoftHere()) {
            softGo(window.location.href, false);
        }
    });
})();
