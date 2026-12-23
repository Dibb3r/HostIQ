(function () {
    var input = document.querySelector('[data-referent-search]');
    if (!input) return;
    var box = document.querySelector('[data-referent-list]');
    var idField = document.querySelector('[name=host_user_id]');
    var formField = document.querySelector('[name=host_formazione_id]');
    var emailField = document.querySelector('[name=host_email]');
    var phoneField = document.querySelector('[name=host_phone]');
    var emailShow = document.querySelector('[data-host-email-show]');
    var phoneShow = document.querySelector('[data-host-phone-show]');
    var wrap = input.closest('.referent');
    var mask = wrap && wrap.getAttribute('data-mask-host') === '1';
    var note = document.getElementById('shift-note');
    var timer = null;

    function maskEmail(email) {
        email = String(email || '').trim();
        if (!email) return '';
        var at = email.indexOf('@');
        if (at < 0) return '•••';
        var local = email.slice(0, at);
        var domain = email.slice(at + 1);
        var dot = domain.indexOf('.');
        var domainMask = dot < 0
            ? (domain ? domain.charAt(0) : '') + '•••'
            : (domain ? domain.charAt(0) : '') + '•••' + domain.slice(dot);
        return (local ? local.charAt(0) : '') + '•••@' + domainMask;
    }

    function maskPhone(phone) {
        phone = String(phone || '').trim();
        if (!phone) return '';
        var digits = phone.replace(/\D+/g, '');
        if (!digits) return '•••';
        var keep = Math.min(3, digits.length);
        var hidden = Math.max(3, digits.length - keep);
        return new Array(hidden + 1).join('•') + digits.slice(-keep);
    }

    function setContactLock(locked) {
        [emailShow, phoneShow].forEach(function (field) {
            if (!field) return;
            field.readOnly = locked;
            field.classList.toggle('is-masked', locked);
        });
    }

    function writeContacts(email, phone, obscured) {
        if (emailField) emailField.value = email || '';
        if (phoneField) phoneField.value = phone || '';
        if (mask) {
            if (emailShow) emailShow.value = obscured ? maskEmail(email) : (email || '');
            if (phoneShow) phoneShow.value = obscured ? maskPhone(phone) : (phone || '');
            setContactLock(!!obscured);
        }
    }

    function paintShift() {
        if (!note) return;
        var area = document.querySelector('[name=area]:checked');
        var email = emailField ? emailField.value.trim() : '';
        if (!area || (area.value !== 'warehouse' && area.value !== 'cantiere') || email === '') {
            note.textContent = '';
            note.className = 'hint';
            return;
        }
        var url = note.getAttribute('data-shift-url');
        var gate = input.getAttribute('data-gate') || '';
        fetch(url + '?email=' + encodeURIComponent(email) + '&g=' + encodeURIComponent(gate), { credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                note.textContent = data.note || '';
                note.className = 'hint' + (data.warn ? ' is-warn' : '');
            })
            .catch(function () { note.textContent = ''; });
    }

    if (mask) {
        if (emailShow && emailField) {
            emailShow.addEventListener('input', function () {
                if (emailShow.readOnly) return;
                emailField.value = emailShow.value;
            });
        }
        if (phoneShow && phoneField) {
            phoneShow.addEventListener('input', function () {
                if (phoneShow.readOnly) return;
                phoneField.value = phoneShow.value;
            });
        }
        if ((emailShow && emailShow.readOnly) || (phoneShow && phoneShow.readOnly)) {
            setContactLock(true);
        }
    }

    input.addEventListener('input', function () {
        if (idField) idField.value = '';
        if (formField) formField.value = '';
        if (mask && ((emailShow && emailShow.readOnly) || (phoneShow && phoneShow.readOnly))) {
            writeContacts('', '', false);
        }
        window.clearTimeout(timer);
        var q = input.value.trim();
        if (q.length < 2) {
            box.hidden = true;
            return;
        }
        timer = window.setTimeout(function () {
            var gate = input.getAttribute('data-gate') || '';
            fetch(input.getAttribute('data-url') + '?q=' + encodeURIComponent(q) + '&g=' + encodeURIComponent(gate), { credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (rows) {
                    box.innerHTML = '';
                    rows.forEach(function (row) {
                        var button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'suggest';
                        button.textContent = mask
                            ? (row.name + (row.hint ? ' · ' + row.hint : ''))
                            : (row.name + (row.hint ? ' · ' + row.hint : '') + (row.email ? ' — ' + row.email : ''));
                        button.addEventListener('click', function () {
                            input.value = row.name;
                            if (idField) idField.value = row.id || '';
                            if (formField) formField.value = row.formazione_id || '';
                            if (mask) {
                                if (emailField) emailField.value = '';
                                if (phoneField) phoneField.value = '';
                                if (emailShow) emailShow.value = row.email || '';
                                if (phoneShow) phoneShow.value = row.phone || '';
                                setContactLock(true);
                            } else {
                                writeContacts(row.email || '', row.phone || '', false);
                            }
                            box.hidden = true;
                            paintShift();
                        });
                        box.appendChild(button);
                    });
                    box.hidden = rows.length === 0;
                })
                .catch(function () { box.hidden = true; });
        }, 220);
    });

    document.querySelectorAll('[name=area]').forEach(function (radio) {
        radio.addEventListener('change', paintShift);
    });
    if (emailField) emailField.addEventListener('change', paintShift);
    if (emailShow) emailShow.addEventListener('change', paintShift);
})();
