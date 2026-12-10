(function () {
    'use strict';

    var ytReadyCallbacks = [];
    var ytApiLoading = false;

    function whenYtApiReady(cb) {
        if (window.YT && window.YT.Player) {
            cb();
            return;
        }
        ytReadyCallbacks.push(cb);
        var prev = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = function () {
            if (typeof prev === 'function') prev();
            ytReadyCallbacks.splice(0).forEach(function (fn) { fn(); });
        };
        if (!ytApiLoading && !document.querySelector('script[src*="youtube.com/iframe_api"]')) {
            ytApiLoading = true;
            var s = document.createElement('script');
            s.src = 'https://www.youtube.com/iframe_api';
            s.async = true;
            document.head.appendChild(s);
        }
    }

    function ytStageSize(slide) {
        var media = slide.closest('.welcome-media') || slide.parentElement || slide;
        var w = media.clientWidth || window.innerWidth || 1280;
        var h = media.clientHeight || window.innerHeight || 720;
        return { w: Math.max(1, w), h: Math.max(1, h) };
    }

    function fitYtCover(slide) {
        if (!slide) return;
        var iframe = slide.querySelector('iframe');
        if (!iframe) return;
        var stage = ytStageSize(slide);
        var ratio = 16 / 9;
        var w;
        var h;
        if (stage.w / stage.h > ratio) {
            w = stage.w;
            h = stage.w / ratio;
        } else {
            h = stage.h;
            w = stage.h * ratio;
        }
        iframe.setAttribute('width', String(Math.round(w)));
        iframe.setAttribute('height', String(Math.round(h)));
        iframe.style.cssText = [
            'position:absolute',
            'top:50%',
            'left:50%',
            'width:' + Math.round(w) + 'px',
            'height:' + Math.round(h) + 'px',
            'max-width:none',
            'max-height:none',
            'transform:translate(-50%,-50%)',
            'border:0',
            'pointer-events:none',
        ].join(';');
    }

    function bindYtCoverResize(slide) {
        if (slide._ytCoverBound) return;
        slide._ytCoverBound = true;
        var tick = function () { fitYtCover(slide); };
        window.addEventListener('resize', tick);
        window.addEventListener('orientationchange', tick);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', tick);
        }
        document.addEventListener('kiosk:view', tick);
    }

    function clearTimer(slide, key) {
        if (slide && slide[key]) {
            clearTimeout(slide[key]);
            slide[key] = 0;
        }
    }

    function destroyYtPlayer(slide) {
        if (!slide) return;
        clearTimer(slide, '_ytWatchdog');
        if (slide._ytPlayer) {
            try {
                if (typeof slide._ytPlayer.destroy === 'function') {
                    slide._ytPlayer.destroy();
                }
            } catch (e) { /* ignore */ }
            slide._ytPlayer = null;
        }
        // Rimuovi eventuali iframe residui; al prossimo play si ricrea il mount
        Array.prototype.slice.call(slide.querySelectorAll('iframe, .welcome-yt-frame')).forEach(function (el) {
            try { el.remove(); } catch (e2) { /* ignore */ }
        });
    }

    function ensureYtPlayer(slide, onEnded) {
        if (slide._ytPlayer) return slide._ytPlayer;
        var id = slide.getAttribute('data-youtube-id') || '';
        if (!id) return null;
        var stage = ytStageSize(slide);
        var mount = document.createElement('div');
        mount.className = 'welcome-yt-frame';
        slide.appendChild(mount);
        var loop = slide.getAttribute('data-youtube-loop') === '1';
        bindYtCoverResize(slide);
        var playerVars = {
            autoplay: 0,
            mute: 1,
            controls: 0,
            playsinline: 1,
            rel: 0,
            modestbranding: 1,
            fs: 0,
            iv_load_policy: 3,
            disablekb: 1,
        };
        if (loop) {
            playerVars.loop = 1;
            playerVars.playlist = id;
        }
        slide._ytPlayer = new YT.Player(mount, {
            host: 'https://www.youtube-nocookie.com',
            width: stage.w,
            height: stage.h,
            videoId: id,
            playerVars: playerVars,
            events: {
                onReady: function (event) {
                    try { event.target.mute(); } catch (e) { /* ignore */ }
                    fitYtCover(slide);
                    if (typeof slide._ytReadyCb === 'function') {
                        slide._ytReadyCb(event.target);
                    }
                },
                onStateChange: function (event) {
                    if (event.data === YT.PlayerState.PLAYING) {
                        fitYtCover(slide);
                        slide.classList.add('is-ready');
                        if (typeof slide._ytPlayingCb === 'function') {
                            slide._ytPlayingCb();
                        }
                        if (!loop && slide.classList.contains('is-on')) {
                            armYtWatchdog(slide, onEnded);
                        }
                    }
                    if (event.data === YT.PlayerState.ENDED) {
                        clearTimer(slide, '_ytWatchdog');
                        if (typeof onEnded === 'function') onEnded();
                    }
                },
                onError: function () {
                    clearTimer(slide, '_ytWatchdog');
                    if (typeof onEnded === 'function') onEnded();
                },
            },
        });
        setTimeout(function () { fitYtCover(slide); }, 50);
        return slide._ytPlayer;
    }

    function armYtWatchdog(slide, onEnded) {
        clearTimer(slide, '_ytWatchdog');
        if (!slide || !slide._ytPlayer || typeof slide._ytPlayer.getDuration !== 'function') return;
        var duration = 0;
        try { duration = Number(slide._ytPlayer.getDuration()) || 0; } catch (e) { duration = 0; }
        if (duration < 1) return;
        slide._ytWatchdog = setTimeout(function () {
            if (!slide.classList.contains('is-on')) return;
            if (typeof onEnded === 'function') onEnded();
        }, Math.ceil(duration * 1000) + 1500);
    }

    function freezeYtAtEnd(slide) {
        if (!slide || !slide._ytPlayer) return;
        clearTimer(slide, '_ytWatchdog');
        try {
            var d = Number(slide._ytPlayer.getDuration()) || 0;
            if (d > 0.3 && typeof slide._ytPlayer.seekTo === 'function') {
                slide._ytPlayer.seekTo(Math.max(0, d - 0.25), true);
            }
        } catch (e) { /* ignore */ }
        try {
            if (typeof slide._ytPlayer.pauseVideo === 'function') {
                slide._ytPlayer.pauseVideo();
            }
        } catch (e2) { /* ignore */ }
        // Resta visibile (ultimo frame) finché il file non è pronto
        slide.classList.add('is-ready');
    }

    function stopFile(video) {
        if (!video) return;
        clearTimer(video, '_fileFailTimer');
        try { video.pause(); } catch (e) { /* ignore */ }
        video.classList.remove('is-ready');
        video.classList.remove('is-pending');
    }

    function videoSrc(video) {
        if (!video) return '';
        var src = video.currentSrc || video.src || '';
        if (src) return src;
        var source = video.querySelector('source');
        return source ? (source.getAttribute('src') || '') : '';
    }

    function prepareFileVideo(video) {
        if (!video || video.tagName !== 'VIDEO') return;
        video.muted = true;
        video.defaultMuted = true;
        video.volume = 0;
        video.playsInline = true;
        video.setAttribute('muted', '');
        video.setAttribute('playsinline', '');
        video.setAttribute('webkit-playsinline', '');
        video.preload = 'auto';
        // Se il browser non ha ancora una currentSrc, forza src sull'elemento
        if (!video.getAttribute('src')) {
            var href = videoSrc(video);
            if (href) {
                video.setAttribute('src', href);
            }
        }
    }

    /**
     * Avvia MP4 e chiama onSuccess solo se play() riesce davvero.
     * onFail se errore o timeout — il chiamante tiene YouTube a video.
     */
    function playFileVideo(video, onSuccess, onFail) {
        if (!video) {
            if (typeof onFail === 'function') onFail();
            return;
        }
        prepareFileVideo(video);
        clearTimer(video, '_fileFailTimer');

        var settled = false;
        var succeed = function () {
            if (settled) return;
            settled = true;
            clearTimer(video, '_fileFailTimer');
            video.classList.add('is-ready');
            if (typeof onSuccess === 'function') onSuccess();
        };
        var fail = function () {
            if (settled) return;
            settled = true;
            clearTimer(video, '_fileFailTimer');
            try { video.pause(); } catch (e) { /* ignore */ }
            video.classList.remove('is-ready');
            if (typeof onFail === 'function') onFail();
        };

        var onError = function () {
            video.removeEventListener('error', onError);
            fail();
        };
        video.addEventListener('error', onError);

        var tryPlay = function () {
            if (settled) return;
            var p = video.play();
            if (p && typeof p.then === 'function') {
                p.then(function () {
                    // play risolto: aspetta almeno un frame playing
                    if (!video.paused) succeed();
                    else fail();
                }).catch(function () {
                    // riprova dopo un po' di buffer
                    setTimeout(function () {
                        if (settled) return;
                        var p2 = video.play();
                        if (p2 && typeof p2.then === 'function') {
                            p2.then(function () { succeed(); }).catch(function () { fail(); });
                        } else if (!video.paused) {
                            succeed();
                        } else {
                            fail();
                        }
                    }, 700);
                });
            } else if (!video.paused) {
                succeed();
            }
        };

        var start = function () {
            if (settled) return;
            try {
                if (video.readyState >= 1 && video.currentTime > 0.05) {
                    video.currentTime = 0;
                }
            } catch (e) { /* ignore */ }
            tryPlay();
        };

        if (video.readyState >= 3) {
            start();
        } else {
            var onCan = function () {
                video.removeEventListener('canplay', onCan);
                video.removeEventListener('loadeddata', onCan);
                start();
            };
            video.addEventListener('canplay', onCan);
            video.addEventListener('loadeddata', onCan);
            // Non chiamare load() se sta già bufferizzando: resetta il download
            if (video.readyState === 0) {
                try { video.load(); } catch (e2) { /* ignore */ }
            }
        }

        video.addEventListener('playing', function onPlaying() {
            video.removeEventListener('playing', onPlaying);
            succeed();
        });

        // Timeout lungo per MP4 grandi (moov in coda): se fallisce, resta YouTube
        video._fileFailTimer = setTimeout(function () {
            if (!settled) fail();
        }, 20000);
    }

    function playYoutubeSlide(slide, onReady) {
        whenYtApiReady(function () {
            var marked = false;
            var mark = function () {
                if (marked) return;
                marked = true;
                fitYtCover(slide);
                slide.classList.add('is-ready');
                if (typeof onReady === 'function') onReady();
            };
            slide._ytPlayingCb = mark;
            var loop = slide.getAttribute('data-youtube-loop') === '1';
            var player = ensureYtPlayer(slide, slide._onEnded);

            var kick = function (p) {
                if (!p) return;
                try { p.mute(); } catch (e) { /* ignore */ }
                try { p.seekTo(0, true); } catch (e2) { /* ignore */ }
                try { p.playVideo(); } catch (e3) { /* ignore */ }
                if (!loop) armYtWatchdog(slide, slide._onEnded);
                setTimeout(mark, 500);
            };

            if (player && typeof player.playVideo === 'function') {
                kick(player);
            } else {
                slide._ytReadyCb = function (p) { kick(p || slide._ytPlayer); };
            }
            fitYtCover(slide);
        });
    }

    function setupVideoRotation() {
        var root = document.querySelector('[data-welcome-media]');
        var slides = Array.prototype.slice.call(document.querySelectorAll('[data-video-slide]'));
        if (!slides.length) return;
        if (root && root.dataset.rotationBound === '1') {
            var cur = slides.find(function (s) { return s.classList.contains('is-on'); }) || slides[0];
            if (cur.tagName === 'VIDEO') {
                playFileVideo(cur);
            } else {
                playYoutubeSlide(cur);
            }
            return;
        }
        if (root) root.dataset.rotationBound = '1';

        var i = Math.max(0, slides.findIndex(function (v) { return v.classList.contains('is-on'); }));
        if (i < 0) i = 0;
        var multi = slides.length > 1;
        var advancing = false;

        function setActive(index) {
            slides.forEach(function (slide, n) {
                var on = n === index;
                slide.classList.toggle('is-on', on);
                slide.classList.remove('is-pending');
                if (!on) {
                    if (slide.tagName === 'VIDEO') {
                        stopFile(slide);
                    } else {
                        // Distruggi YT quando non serve: libera decoder per l'MP4
                        destroyYtPlayer(slide);
                        slide.classList.remove('is-ready');
                    }
                }
            });
        }

        function prefetchNext(index) {
            if (!multi) return;
            var next = slides[(index + 1) % slides.length];
            if (next && next.tagName === 'VIDEO') {
                prepareFileVideo(next);
                if (next.readyState === 0) {
                    try { next.load(); } catch (e) { /* ignore */ }
                }
            }
        }

        function show(index) {
            advancing = false;
            var target = slides[index];
            setActive(index);
            if (target.tagName === 'VIDEO') {
                playFileVideo(target, function () {
                    prefetchNext(index);
                }, function () {
                    // File non parte: salta al successivo (o ripeti se solo)
                    if (multi) {
                        advancing = false;
                        i = (index + 1) % slides.length;
                        // Evita loop stretto sullo stesso file rotto
                        if (slides[i] === target && slides.length > 1) {
                            i = (i + 1) % slides.length;
                        }
                        show(i);
                    }
                });
            } else {
                playYoutubeSlide(target, function () {
                    prefetchNext(index);
                });
            }
        }

        /**
         * YouTube finito → NON spegnere ancora YT.
         * Congela l'ultimo frame, prova l'MP4 sopra; solo se play ok, allora togli YT.
         */
        function advanceFromYoutube(ytSlide) {
            if (!ytSlide || !ytSlide.classList.contains('is-on')) return;
            if (!multi) {
                playYoutubeSlide(ytSlide);
                return;
            }
            if (advancing) return;
            advancing = true;

            var nextIndex = (i + 1) % slides.length;
            var next = slides[nextIndex];
            freezeYtAtEnd(ytSlide);

            if (next.tagName !== 'VIDEO') {
                i = nextIndex;
                show(i);
                return;
            }

            next.classList.add('is-pending');
            prepareFileVideo(next);

            playFileVideo(next, function () {
                // MP4 ok: ora sì, passa a lui e distruggi YouTube
                i = nextIndex;
                advancing = false;
                setActive(i);
                next.classList.add('is-on');
                next.classList.add('is-ready');
                next.classList.remove('is-pending');
                prefetchNext(i);
            }, function () {
                // MP4 fallito: resta su YouTube e riprova più tardi / riparti YT
                next.classList.remove('is-pending');
                next.classList.remove('is-ready');
                advancing = false;
                try { ytSlide.classList.add('is-on'); } catch (e) { /* ignore */ }
                playYoutubeSlide(ytSlide);
            });
        }

        function advanceFromFile(fileSlide) {
            if (!fileSlide || !fileSlide.classList.contains('is-on')) return;
            if (!multi) {
                playFileVideo(fileSlide);
                return;
            }
            if (advancing) return;
            advancing = true;
            i = (i + 1) % slides.length;
            show(i);
        }

        slides.forEach(function (slide) {
            if (slide.tagName === 'VIDEO') {
                prepareFileVideo(slide);
                slide._onEnded = function () { advanceFromFile(slide); };
                slide.addEventListener('ended', function () { advanceFromFile(slide); });
            } else {
                slide._onEnded = function () { advanceFromYoutube(slide); };
            }
        });

        show(i);
    }

    function init() {
        if (document.querySelector('[data-video-slide]')) {
            setupVideoRotation();
            return;
        }
        document.querySelectorAll('[data-welcome-video]').forEach(function (video) {
            video.classList.add('is-on');
            playFileVideo(video);
        });
    }

    document.addEventListener('kiosk:view', init);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
