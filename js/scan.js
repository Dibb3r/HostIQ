(function () {
    'use strict';

    var root = document.getElementById('qr-reader');
    var status = document.getElementById('scan-status');
    var cameraBtn = document.getElementById('scan-camera-go');
    var gate = (root && root.getAttribute('data-gate')) || '';
    var flow = (root && root.getAttribute('data-mode')) || 'in';
    var preferred = root && root.getAttribute('data-facing') === 'user' ? 'user' : 'environment';
    var facingMode = preferred;
    var isTouch = window.matchMedia('(pointer: coarse)').matches
        || /iPad|Tablet|Android/i.test(navigator.userAgent || '');
    var scanner = null;
    var scanning = false;
    var submitted = false;
    var cameraReady = false;
    var booted = false;
    var asking = false;

    var scanConfig = {
        fps: 15,
        qrbox: function (w, h) {
            var size = Math.floor(Math.min(w, h) * 0.82);
            size = Math.max(220, Math.min(size, Math.min(w, h) - 24));
            return { width: size, height: size };
        },
        aspectRatio: 1,
        disableFlip: false,
        experimentalFeatures: {
            useBarCodeDetectorIfSupported: true,
        },
    };

    function setStatus(message) {
        if (status) status.textContent = message;
    }

    function setCameraBtnVisible(show) {
        if (!cameraBtn) return;
        cameraBtn.hidden = !show;
        cameraBtn.disabled = !show;
    }

    function extract(text) {
        var raw = String(text || '').trim();
        if (!raw) return null;
        try {
            var url = new URL(raw);
            if (url.searchParams.get('t')) return { t: url.searchParams.get('t') };
            if (url.searchParams.get('b')) return { b: url.searchParams.get('b') };
            if (url.searchParams.get('r')) return { r: String(url.searchParams.get('r')).toUpperCase() };
            if (url.searchParams.get('c')) return { c: String(url.searchParams.get('c')).toUpperCase() };
            var parts = url.pathname.split('/').filter(Boolean);
            var last = parts[parts.length - 1] || '';
            if (/^[a-f0-9]{32,64}$/i.test(last)) return { t: last };
        } catch (error) {
            /* testo libero */
        }
        var mB = raw.match(/[?&]b=([a-f0-9]{32,64})/i);
        if (mB) return { b: mB[1] };
        var mT = raw.match(/[?&]t=([a-f0-9]{32,64})/i);
        if (mT) return { t: mT[1] };
        var mR = raw.match(/[?&]r=([A-Z0-9]{3,64})/i);
        if (mR) return { r: mR[1].toUpperCase() };
        var mC = raw.match(/[?&]c=([A-Z0-9]{6,8})/i);
        if (mC) return { c: mC[1].toUpperCase() };
        var match = raw.match(/[a-f0-9]{32,64}/i);
        if (match) return { t: match[0] };
        var code = raw.toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (/^[A-Z0-9]{6,8}$/.test(code)) return { c: code };
        if (/^[A-Z0-9]{3,64}$/.test(code)) return { r: code };
        return null;
    }

    function go(found) {
        if (submitted || !found) return;
        submitted = true;
        var target = 'go.php?g=' + encodeURIComponent(gate) + '&mode=' + encodeURIComponent(flow);
        if (found.b) target += '&b=' + encodeURIComponent(found.b);
        else if (found.r) target += '&r=' + encodeURIComponent(found.r);
        else if (found.c) target += '&c=' + encodeURIComponent(found.c);
        else target += '&t=' + encodeURIComponent(found.t);
        window.location.href = target;
    }

    function stopScanner() {
        if (!scanner || !scanning) {
            return Promise.resolve();
        }
        scanning = false;
        return scanner.stop().then(function () {
            return scanner.clear();
        }).catch(function () {
            /* ignore */
        });
    }

    function cameraConfig(mode) {
        return {
            facingMode: mode,
            width: { ideal: 1280 },
            height: { ideal: 720 },
        };
    }

    function startWithFacing(mode) {
        var onSuccess = function (text) {
            var found = extract(text);
            if (!found) return;
            stopScanner().finally(function () {
                go(found);
            });
        };
        // Prima vincolo morbido: «exact» su alcuni PC/tablet blocca l'avvio.
        return scanner.start(
            cameraConfig(mode),
            scanConfig,
            onSuccess,
            function () { /* nessuno frame utile */ }
        ).catch(function () {
            return scanner.start(
                { facingMode: { exact: mode }, width: { ideal: 1280 }, height: { ideal: 720 } },
                scanConfig,
                onSuccess,
                function () { /* nessuno frame utile */ }
            );
        });
    }

    function failMessage(err) {
        var name = err && err.name ? String(err.name) : '';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            return 'Permesso fotocamera negato. Tocca il lucchetto nella barra indirizzi, consenti la fotocamera e riprova.';
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            return 'Nessuna fotocamera trovata su questo dispositivo. Digita il codice qui sotto.';
        }
        if (!window.isSecureContext) {
            return 'La fotocamera richiede HTTPS. Apri il totem da https:// e riprova.';
        }
        if (isTouch) {
            return 'Fotocamera non disponibile. Usa il codice RFID o invito qui sotto, oppure cambia la fotocamera in HostIQ → Ingressi.';
        }
        return 'Fotocamera non disponibile. Digita il codice RFID o invito qui sotto, oppure imposta «Frontale» in HostIQ → Ingressi.';
    }

    function startScanner() {
        if (!cameraReady || scanning) return;
        submitted = false;
        setCameraBtnVisible(false);
        setStatus('Avvio fotocamera…');
        if (!scanner) {
            scanner = new Html5Qrcode('qr-reader', { verbose: false });
        }

        var modesToTry = facingMode === 'environment'
            ? ['environment', 'user']
            : ['user', 'environment'];

        function tryMode(index) {
            if (index >= modesToTry.length) {
                setCameraBtnVisible(true);
                setStatus(failMessage());
                return;
            }
            var mode = modesToTry[index];
            startWithFacing(mode).then(function () {
                scanning = true;
                facingMode = mode;
                setCameraBtnVisible(false);
                setStatus(
                    'Fotocamera ' + (mode === 'user' ? 'frontale' : 'posteriore') +
                    ' attiva — avvicina il QR (meglio a tutto schermo dal pass).'
                );
            }).catch(function (err) {
                console.warn('Camera', mode, err);
                stopScanner().finally(function () {
                    tryMode(index + 1);
                });
            });
        }

        tryMode(0);
        setTimeout(function () {
            if (!scanning && !submitted) {
                setCameraBtnVisible(true);
                setStatus(failMessage());
            }
        }, 8000);
    }

    function requestCameraAndStart() {
        if (asking || scanning) return;
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            setStatus(failMessage());
            setCameraBtnVisible(true);
            return;
        }
        asking = true;
        setStatus('Chrome deve chiedere il permesso fotocamera…');
        // Solo video: il QR non usa il microfono. Il tap serve a far comparire il consenso.
        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: preferred },
        }).then(function (stream) {
            stream.getTracks().forEach(function (track) {
                track.stop();
            });
            asking = false;
            startScanner();
        }).catch(function (err) {
            asking = false;
            console.warn('getUserMedia', err);
            setCameraBtnVisible(true);
            setStatus(failMessage(err));
        });
    }

    function maybeAutoStart() {
        if (!navigator.permissions || typeof navigator.permissions.query !== 'function') {
            setCameraBtnVisible(true);
            setStatus('Tocca «Attiva fotocamera» per inquadrare il QR.');
            return;
        }
        navigator.permissions.query({ name: 'camera' }).then(function (result) {
            if (result && result.state === 'granted') {
                startScanner();
                return;
            }
            setCameraBtnVisible(true);
            if (result && result.state === 'denied') {
                setStatus('Permesso fotocamera negato. Tocca il lucchetto nella barra indirizzi, consenti la fotocamera e riprova.');
                return;
            }
            setStatus('Tocca «Attiva fotocamera»: Chrome chiederà il permesso.');
        }).catch(function () {
            setCameraBtnVisible(true);
            setStatus('Tocca «Attiva fotocamera» per inquadrare il QR.');
        });
    }

    var manual = document.getElementById('scan-manual');
    var manualBtn = document.getElementById('scan-manual-go');
    if (manual && manualBtn) {
        function useManual() {
            var found = extract(manual.value);
            if (!found) {
                setStatus('Inserisci il codice RFID del badge, il codice invito (8 caratteri) o il link del pass.');
                return;
            }
            go(found);
        }
        manualBtn.addEventListener('click', useManual);
        manual.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                useManual();
            }
        });
    }

    if (cameraBtn) {
        cameraBtn.addEventListener('click', function () {
            requestCameraAndStart();
        });
    }

    function bootScanner() {
        if (booted) return;
        booted = true;
        cameraReady = typeof Html5Qrcode !== 'undefined' && !!root;
        if (!cameraReady) {
            setCameraBtnVisible(false);
            setStatus('Lettore QR non disponibile. Puoi comunque digitare il codice RFID o invito.');
            return;
        }

        maybeAutoStart();

        document.addEventListener('kiosk:beforeview', function () {
            stopScanner();
            submitted = true;
        });

        document.addEventListener('visibilitychange', function () {
            if (document.hidden && scanning) {
                stopScanner().finally(function () {
                    setStatus('Fotocamera in pausa.');
                    setCameraBtnVisible(true);
                });
            } else if (!document.hidden && !scanning && !submitted) {
                maybeAutoStart();
            }
        });
    }

    function waitForQrLib(attempt) {
        if (typeof Html5Qrcode !== 'undefined' || attempt >= 40) {
            bootScanner();
            return;
        }
        setTimeout(function () {
            waitForQrLib(attempt + 1);
        }, 50);
    }

    if (!root) {
        setStatus('Lettore QR non disponibile. Puoi comunque digitare il codice RFID o invito.');
    } else {
        waitForQrLib(0);
    }
})();
