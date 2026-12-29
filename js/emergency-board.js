(function () {
    'use strict';

    var root = document.getElementById('emergency-board');
    if (!root) return;

    var apiUrl = root.getAttribute('data-api') || '';
    var branchId = root.getAttribute('data-branch') || '0';
    var csrf = root.getAttribute('data-csrf') || '';
    var gate = root.getAttribute('data-gate') || '';
    var canOperate = root.getAttribute('data-operate') === '1';
    var exportUrl = root.getAttribute('data-export') || '';
    var tab = 'missing';
    var q = '';
    var busy = false;
    var state = null;
    var extraOpen = false;
    var extraName = '';
    var extraCompany = '';
    var lastSignature = '';

    function t(key, fallback, replace) {
        var map = window.HQ_I18N || {};
        var text = map[key] || fallback || key;
        if (replace) {
            Object.keys(replace).forEach(function (k) {
                text = String(text).split(':' + k).join(String(replace[k]));
            });
        }
        return text;
    }

    var kindLabel = {
        visitor: t('guest', 'Ospite'),
        consultant: t('consultant', 'Consulente'),
        employee: t('employee', 'Dipendente'),
        supplier: t('supplier', 'Fornitore / cliente'),
        other: t('other', 'Altro')
    };

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function matches(person) {
        if (!q) return true;
        var hay = [
            person.display_name,
            person.company,
            person.host_name,
            person.badge_number,
            person.place_label
        ].join(' ').toLowerCase();
        return hay.indexOf(q) !== -1;
    }

    function confirmLabel(source) {
        if (source === 'manual') return t('manual', 'Confermato a mano');
        if (source === 'rfid') return t('rfid', 'Rilevato RFID');
        if (source === 'both') return t('both', 'RFID + manuale');
        return '';
    }

    function captureUiDrafts() {
        var details = root.querySelector('.em-extra');
        if (details) {
            extraOpen = !!details.open;
        }
        var nameInput = root.querySelector('[data-extra-name]');
        var companyInput = root.querySelector('[data-extra-company]');
        if (nameInput) {
            extraName = nameInput.value || '';
        }
        if (companyInput) {
            extraCompany = companyInput.value || '';
        }
        var search = root.querySelector('[data-search]');
        if (search && document.activeElement === search) {
            q = (search.value || '').trim().toLowerCase();
        }
    }

    function activeField() {
        var el = document.activeElement;
        if (!el || !root.contains(el)) {
            return '';
        }
        if (el.getAttribute('data-search') !== null) {
            return 'search';
        }
        if (el.getAttribute('data-extra-name') !== null) {
            return 'extra-name';
        }
        if (el.getAttribute('data-extra-company') !== null) {
            return 'extra-company';
        }
        return '';
    }

    function stateSignature(s) {
        if (!s) {
            return '';
        }
        var miss = (s.missing || []).map(function (p) {
            return p.id + ':' + (p.status || '') + ':' + (p.confirm_source || '');
        }).join('|');
        var safe = (s.safe || []).map(function (p) {
            return p.id + ':' + (p.status || '') + ':' + (p.confirm_source || '');
        }).join('|');
        var c = s.counts || {};
        return [
            s.active ? '1' : '0',
            (s.event && s.event.id) || '',
            c.missing || 0,
            c.safe || 0,
            c.total || 0,
            c.preview || 0,
            miss,
            safe
        ].join('#');
    }

    function post(action, extra) {
        if (busy) return Promise.resolve(null);
        busy = true;
        root.classList.add('is-busy');
        var body = Object.assign({
            action: action,
            branch: branchId,
            csrf: csrf,
            g: gate
        }, extra || {});
        return fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify(body)
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                busy = false;
                root.classList.remove('is-busy');
                if (data && data.state) {
                    state = data.state;
                    lastSignature = stateSignature(state);
                    render({ force: true });
                }
                if (data && data.ok === false && data.error) {
                    flash(data.error, true);
                } else if (data && data.ok && data.warning) {
                    flash(data.warning, true);
                } else if (data && data.ok && data.message) {
                    flash(data.message, false);
                }
                return data;
            })
            .catch(function () {
                busy = false;
                root.classList.remove('is-busy');
                flash(t('offline', 'Connessione non disponibile.'), true);
                return null;
            });
    }

    function load() {
        var url = apiUrl
            + (apiUrl.indexOf('?') >= 0 ? '&' : '?')
            + 'branch=' + encodeURIComponent(branchId)
            + (gate ? '&g=' + encodeURIComponent(gate) : '');
        return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!(data && data.state)) {
                    return;
                }
                state = data.state;
                var sig = stateSignature(state);
                var clock = root.querySelector('[data-clock]');
                if (clock) {
                    clock.textContent = t('updated', 'Aggiornato alle :time', { time: state.server_time || '' });
                }
                if (sig === lastSignature && root.querySelector('.em-top')) {
                    return;
                }
                lastSignature = sig;
                render({ keepFocus: activeField() });
            })
            .catch(function () { /* silent poll */ });
    }

    function flash(msg, err) {
        var el = root.querySelector('[data-flash]');
        if (!el) return;
        el.hidden = !msg;
        el.textContent = msg || '';
        el.className = 'em-flash' + (err ? ' is-err' : ' is-ok');
        if (msg) {
            setTimeout(function () {
                if (el.textContent === msg) el.hidden = true;
            }, err ? 9000 : 4500);
        }
    }

    function card(person, safe) {
        var meta = [];
        meta.push(kindLabel[person.kind] || person.kind || '');
        if (person.company) meta.push(person.company);
        if (person.badge_number) meta.push(t('badgeN', 'Badge n° :n', { n: person.badge_number }));
        var host = person.host_name
            ? (t('host', 'Referente: :name', { name: person.host_name }) + (person.host_phone ? ' · ' + person.host_phone : ''))
            : '';
        var place = person.place_label
            ? (((person.area === 'warehouse')
                ? t('warehouse', 'Magazzino')
                : (person.area === 'cantiere' ? t('cantiere', 'Cantiere') : t('offices', 'Uffici')))
                + ' — ' + person.place_label)
            : '';
        var assigned = person.assigned_instruction
            ? t('goTo', 'Vai a: :point', { point: person.assigned_instruction })
            : '';
        var how = confirmLabel(person.confirm_source || '');
        var actions = '';
        if (canOperate) {
            if (safe) {
                actions = '<button type="button" class="em-btn em-btn-ghost" data-unmark="' + esc(person.id) + '">' + esc(t('cancel', 'Annulla')) + '</button>';
            } else {
                actions = '<button type="button" class="em-btn em-btn-safe" data-mark="' + esc(person.id) + '">' + esc(t('safe', 'Al sicuro')) + '</button>';
            }
        }
        return (
            '<article class="em-card' + (safe ? ' is-safe' : '') + '">'
            + '<div class="em-card-main">'
            + '<strong>' + esc(person.display_name) + '</strong>'
            + '<div class="em-meta">' + esc(meta.filter(Boolean).join(' · ')) + '</div>'
            + (place ? '<div class="em-meta">' + esc(place) + '</div>' : '')
            + (assigned ? '<div class="em-meta em-assigned">' + esc(assigned) + '</div>' : '')
            + (host ? '<div class="em-meta">' + esc(host) + '</div>' : '')
            + (how ? '<div class="em-how">' + esc(how) + '</div>' : '')
            + '</div>'
            + (actions ? '<div class="em-card-actions">' + actions + '</div>' : '')
            + '</article>'
        );
    }

    function render(opts) {
        if (!state) return;
        opts = opts || {};
        captureUiDrafts();
        var counts = state.counts || {};
        var active = !!state.active;
        var html = '';

        html += '<div class="em-top">';
        html += '<div><p class="em-kicker" data-clock>' + esc(t('updated', 'Aggiornato alle :time', { time: state.server_time || '' })) + '</p>';
        html += '<h1>' + esc(active ? t('assembly', 'Punto di raccolta') : t('emergency', 'Emergenza')) + '</h1>';
        html += '<p class="em-sub">' + esc(state.branch_name || t('site', 'Sede'));
        if (state.assembly_point) html += ' · ' + esc(state.assembly_point);
        if (active && state.started_at) html += ' · ' + esc(t('started', 'avviata :when', { when: state.started_at }));
        html += '</p></div>';
        if (active) {
            html += '<div class="em-stats">'
                + '<div class="em-stat is-warn"><span>' + esc(counts.missing || 0) + '</span><small>' + esc(t('missing', 'Da recuperare')) + '</small></div>'
                + '<div class="em-stat is-ok"><span>' + esc(counts.safe || 0) + '</span><small>' + esc(t('safe', 'Al sicuro')) + '</small></div>'
                + '<div class="em-stat"><span>' + esc(counts.total || 0) + '</span><small>' + esc(t('listed', 'In elenco')) + '</small></div>'
                + '</div>';
        }
        html += '</div>';
        html += '<p class="em-flash" data-flash hidden></p>';
        if (state.muster_photo_url) {
            html += '<figure class="em-map"><img src="' + esc(state.muster_photo_url) + '" alt="' + esc(t('mapAlt', 'Foto di tutti i punti di raccolta')) + '"><figcaption>' + esc(t('mapCaption', 'Tutti i punti di raccolta. Il primo indicato a ciascuna persona è quello del suo ingresso.')) + '</figcaption></figure>';
        }

        if (!active) {
            html += '<div class="em-idle">';
            html += '<p class="em-lead">' + esc(t('idle', 'All’avvio congela chi è già presente (ospiti, fornitori e consulenti dopo check-in) più i dipendenti onsite dal SW facciale, se collegato.')) + '</p>';
            var pr = state.presenze || {};
            if (pr.configured && pr.ok === false && pr.error) {
                html += '<p class="em-flash is-err" style="display:block">' + esc(pr.error) + '</p>';
            } else if (!pr.configured) {
                html += '<p class="em-flash is-err" style="display:block">' + esc(t('swMissing', 'Dipendenti: API SW presenze non ancora configurata — non verranno aggiunti dalla rilevazione facciale.')) + '</p>';
            } else if (pr.ok) {
                html += '<p class="em-preview-count">' + esc(t('swCount', 'Dipendenti onsite (SW): :n', { n: pr.count || 0 })) + '</p>';
            }
            html += '<p class="em-preview-count">' + esc(t('preview', 'Persone in raccolta: :n', { n: counts.preview || 0 }))
                + ' <span class="em-preview-break">('
                + esc(t('previewBreak', ':inside presenti (check-in) · :emp dipendenti SW', {
                    inside: counts.preview_inside || 0,
                    emp: counts.preview_employees || 0
                }))
                + ')</span></p>';
            if (canOperate) {
                html += '<button type="button" class="em-btn em-btn-danger em-btn-xl" data-start">' + esc(t('start', 'Avvia raccolta')) + '</button>';
            }
            if ((state.preview || []).length) {
                html += '<div class="em-preview-list">';
                state.preview.slice(0, 40).forEach(function (p) {
                    var src = p.source === 'inside' ? t('inside', 'In sede ora')
                        : (p.source === 'presenze' ? t('presenze', 'SW presenze') : '');
                    html += '<div class="em-preview-row"><strong>' + esc(p.display_name) + '</strong>'
                        + '<span>' + esc(kindLabel[p.kind] || '') + (p.company ? ' · ' + esc(p.company) : '')
                        + (src ? ' · ' + esc(src) : '') + '</span></div>';
                });
                html += '</div>';
            }
            html += '</div>';
            root.innerHTML = html;
            bind(opts);
            return;
        }

        html += '<div class="em-toolbar">';
        html += '<div class="em-tabs">'
            + '<button type="button" class="em-tab' + (tab === 'missing' ? ' is-on' : '') + '" data-tab="missing">' + esc(t('missing', 'Da recuperare')) + ' (' + esc(counts.missing || 0) + ')</button>'
            + '<button type="button" class="em-tab' + (tab === 'safe' ? ' is-on' : '') + '" data-tab="safe">' + esc(t('safe', 'Al sicuro')) + ' (' + esc(counts.safe || 0) + ')</button>'
            + '</div>';
        html += '<input class="em-search" type="search" placeholder="' + esc(t('search', 'Cerca nominativo, badge, azienda…')) + '" value="' + esc(q) + '" data-search>';
        html += '</div>';

        var list = tab === 'safe' ? (state.safe || []) : (state.missing || []);
        list = list.filter(matches);
        html += '<div class="em-list">';
        if (!list.length) {
            html += '<p class="em-empty">' + esc(tab === 'safe'
                ? t('emptySafe', 'Nessuno ancora al sicuro. Tocca «Al sicuro» sul nominativo quando lo vedi al punto di raccolta.')
                : t('emptyMissing', 'Elenco da recuperare vuoto.')) + '</p>';
        } else {
            list.forEach(function (p) { html += card(p, tab === 'safe'); });
        }
        html += '</div>';

        if (canOperate) {
            html += '<details class="em-extra"' + (extraOpen ? ' open' : '') + '>'
                + '<summary>' + esc(t('extra', 'Persona presente ma non in elenco')) + '</summary>'
                + '<form class="em-extra-form" data-extra>'
                + '<input name="name" data-extra-name required maxlength="160" placeholder="' + esc(t('name', 'Nome e cognome')) + '" autocomplete="off" value="' + esc(extraName) + '">'
                + '<input name="company" data-extra-company maxlength="160" placeholder="' + esc(t('companyOpt', 'Azienda (opzionale)')) + '" autocomplete="off" value="' + esc(extraCompany) + '">'
                + '<button type="submit" class="em-btn em-btn-safe">' + esc(t('markSafe', 'Segna al sicuro')) + '</button>'
                + '</form></details>';
            var wa = state.whatsapp || {};
            var waReady = !!wa.ready;
            html += '<div class="em-footer">'
                + '<button type="button" class="em-btn em-btn-ghost" data-close">' + esc(t('close', 'Chiudi raccolta')) + '</button>'
                + '<button type="button" class="em-btn em-btn-safe" data-notify">' + esc(t('notify', 'Invia e-mail ai responsabili')) + '</button>'
                + (waReady
                    ? '<button type="button" class="em-btn em-btn-safe" data-notify-wa">' + esc(t('notifyWa', 'Invia allerta WhatsApp ai presenti')) + '</button>'
                    : '<button type="button" class="em-btn em-btn-ghost" disabled title="' + esc(t('waHint', 'Configura WhatsApp in Autenticazione aziendale')) + '">' + esc(t('waMissing', 'WhatsApp non configurato')) + '</button>')
                + (exportUrl
                    ? '<a class="em-btn em-btn-ghost" href="' + esc(exportUrl) + '">' + esc(t('download', 'Scarica report raccolta')) + '</a>'
                    : '')
                + '</div>';
        } else if (exportUrl) {
            html += '<div class="em-footer">'
                + '<a class="em-btn em-btn-ghost" href="' + esc(exportUrl) + '">' + esc(t('download', 'Scarica report raccolta')) + '</a>'
                + '</div>';
        }

        root.innerHTML = html;
        bind(opts);
    }

    function restoreFocus(which) {
        if (!which) return;
        var el = null;
        if (which === 'search') el = root.querySelector('[data-search]');
        if (which === 'extra-name') el = root.querySelector('[data-extra-name]');
        if (which === 'extra-company') el = root.querySelector('[data-extra-company]');
        if (!el) return;
        el.focus();
        try {
            var len = el.value.length;
            el.setSelectionRange(len, len);
        } catch (e) { /* ignore */ }
    }

    function bind(opts) {
        opts = opts || {};
        root.querySelectorAll('[data-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                tab = btn.getAttribute('data-tab') || 'missing';
                render({ force: true });
            });
        });
        var search = root.querySelector('[data-search]');
        if (search) {
            search.addEventListener('input', function () {
                q = (search.value || '').trim().toLowerCase();
                render({ keepFocus: 'search', force: true });
            });
        }
        var details = root.querySelector('.em-extra');
        if (details) {
            details.addEventListener('toggle', function () {
                extraOpen = !!details.open;
            });
        }
        var nameInput = root.querySelector('[data-extra-name]');
        var companyInput = root.querySelector('[data-extra-company]');
        if (nameInput) {
            nameInput.addEventListener('input', function () {
                extraName = nameInput.value || '';
            });
        }
        if (companyInput) {
            companyInput.addEventListener('input', function () {
                extraCompany = companyInput.value || '';
            });
        }
        var start = root.querySelector('[data-start]');
        if (start) {
            start.addEventListener('click', function () {
                if (!confirm(t('confirmStart', 'Avviare la raccolta? L’elenco verrà bloccato ora.'))) return;
                post('start');
            });
        }
        var closeBtn = root.querySelector('[data-close]');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                if (!confirm(t('confirmClose', 'Chiudere la raccolta emergenza?'))) return;
                post('close').then(function () {
                    tab = 'missing';
                    q = '';
                    extraOpen = false;
                    extraName = '';
                    extraCompany = '';
                });
            });
        }
        var notifyBtn = root.querySelector('[data-notify]');
        if (notifyBtn) {
            notifyBtn.addEventListener('click', function () {
                if (!confirm(t('confirmMail', 'Inviare ai responsabili lo stato attuale (punto di raccolta, presenti e assenti)?'))) return;
                post('notify_managers');
            });
        }
        var notifyWa = root.querySelector('[data-notify-wa]');
        if (notifyWa) {
            notifyWa.addEventListener('click', function () {
                if (!confirm(t('confirmWa', 'Inviare l’allerta WhatsApp (messaggio + foto punto raccolta di questa sede) a tutti i presenti con telefono?'))) return;
                post('notify_onsite_whatsapp');
            });
        }
        root.querySelectorAll('[data-mark]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                post('mark', { person_id: Number(btn.getAttribute('data-mark')) });
            });
        });
        root.querySelectorAll('[data-unmark]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                post('unmark', { person_id: Number(btn.getAttribute('data-unmark')) });
            });
        });
        var form = root.querySelector('[data-extra]');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData(form);
                post('add_extra', {
                    name: String(fd.get('name') || ''),
                    company: String(fd.get('company') || '')
                }).then(function (data) {
                    if (data && data.ok) {
                        tab = 'safe';
                        extraName = '';
                        extraCompany = '';
                        extraOpen = false;
                        flash(t('addedSafe', 'Persona aggiunta tra gli al sicuro.'));
                    }
                });
            });
        }
        restoreFocus(opts.keepFocus || '');
    }

    load();
    setInterval(load, 5000);
})();
