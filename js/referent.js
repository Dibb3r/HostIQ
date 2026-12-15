(function () {
    var input = document.querySelector('[data-referent-search]');
    if (!input) return;
    var box = document.querySelector('[data-referent-list]');
    var idField = document.querySelector('[name=host_user_id]');
    var formField = document.querySelector('[name=host_formazione_id]');
    var emailField = document.querySelector('[name=host_email]');
    var note = document.getElementById('shift-note');
    var timer = null;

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

    input.addEventListener('input', function () {
        if (idField) idField.value = '';
        if (formField) formField.value = '';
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
                        button.textContent = row.name + (row.hint ? ' · ' + row.hint : '') + (row.email ? ' — ' + row.email : '');
                        button.addEventListener('click', function () {
                            input.value = row.name;
                            if (idField) idField.value = row.id || '';
                            if (formField) formField.value = row.formazione_id || '';
                            if (emailField) emailField.value = row.email || '';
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
})();
