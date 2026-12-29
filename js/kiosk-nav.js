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

    function copyScript(old) {
        var neu = document.createElement('script');
        Array.prototype.forEach.call(old.attributes || [], function (attr) {
            neu.setAttribute(attr.name, attr.value);
        });
        if (!old.src) {
            neu.textContent = old.textContent;
        } else {
            // Script dinamici sono async: scan.js partirebbe prima di html5-qrcode.
            neu.async = false;
        }
        neu.setAttribute('data-kiosk-page-script', '1');
        return neu;
    }

    function loadScriptNode(old, host, replaceNode) {
        return new Promise(function (resolve) {
            var neu = copyScript(old);
            if (old.src) {
                neu.onload = function () { resolve(); };
                neu.onerror = function () { resolve(); };
            }
            if (replaceNode) {
                replaceNode.replaceWith(neu);
            } else {
                host.appendChild(neu);
            }
            if (!old.src) {
                resolve();
            }
        });
    }

    function runInOrder(nodes, host, replace) {
        var chain = Promise.resolve();
        Array.prototype.forEach.call(nodes, function (node) {
            chain = chain.then(function () {
                return loadScriptNode(node, host, replace ? node : null);
            });
        });
        return chain;
    }

    function activateScripts(root) {
        return runInOrder(root.querySelectorAll('script'), root, true);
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
        if (!main) return Promise.resolve();
        var host = document.querySelector('main') || document.body;
        var nodes = [];
        Array.prototype.forEach.call(main.children, function (node) {
            if (node.tagName !== 'SCRIPT') return;
            var src = node.getAttribute('src') || '';
            if (src.indexOf('kiosk-nav.js') !== -1) return;
            nodes.push(node);
        });
        return runInOrder(nodes, host, false);
    }

    function finishBusy() {
        busy = false;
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

                var nextLang = doc.querySelector('.kiosk-lang');
                var curLang = document.querySelector('.kiosk-lang');
                if (nextLang && curLang) {
                    curLang.replaceWith(nextLang.cloneNode(true));
                }
                if (doc.documentElement && doc.documentElement.lang) {
                    document.documentElement.lang = doc.documentElement.lang;
                }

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

                return activateScripts(curCenter).then(function () {
                    return injectExternalScripts(doc);
                });
            })
            .catch(function () {
                window.location.assign(url);
            })
            .finally(finishBusy);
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

    function langFromFlag(el) {
        if (!el) return '';
        try {
            var href = el.getAttribute('href') || '';
            var fromHref = new URL(href, window.location.href).searchParams.get('lang') || '';
            if (fromHref) return fromHref;
        } catch (error) { /* ignore */ }
        var hreflang = (el.getAttribute('hreflang') || '').toLowerCase();
        if (hreflang.indexOf('zh') === 0) return 'zh';
        return hreflang;
    }

    document.addEventListener('click', function (event) {
        var langBtn = event.target.closest('.kiosk-lang-btn');
        if (langBtn) {
            event.preventDefault();
            var lang = langFromFlag(langBtn);
            if (!lang) return;
            var next = new URL(window.location.href);
            next.searchParams.set('lang', lang);
            window.location.assign(next.toString());
            return;
        }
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
