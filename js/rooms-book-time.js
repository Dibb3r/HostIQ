(function () {
    var startEl = document.getElementById('book-start');
    var endEl = document.getElementById('book-end');
    if (!startEl || !endEl) return;

    function minutesOf(hhmm) {
        if (hhmm === '24:00') return 24 * 60;
        var parts = String(hhmm || '').split(':');
        if (parts.length < 2) return -1;
        return (parseInt(parts[0], 10) * 60) + parseInt(parts[1], 10);
    }

    function durationLabel(minutes) {
        if (minutes < 60) return minutes + ' minuti';
        var hours = Math.floor(minutes / 60);
        var rest = minutes % 60;
        if (rest === 0) return hours === 1 ? '1 ora' : (hours + ' ore');
        return (hours === 0 ? '0,5' : (hours + ',5')) + ' ore';
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function currentDuration() {
        var startMin = minutesOf(startEl.value);
        var endMin = minutesOf(endEl.value);
        var duration = endMin - startMin;
        return duration >= 30 ? duration : 60;
    }

    var keptDuration = currentDuration();

    function rebuildEnd() {
        var startMin = minutesOf(startEl.value);
        if (startMin < 0) return;
        var duration = keptDuration >= 30 ? keptDuration : 60;
        var html = '';
        var selected = '';
        for (var min = startMin + 30; min <= 24 * 60; min += 30) {
            var value = min === 24 * 60 ? '24:00' : (pad(Math.floor(min / 60)) + ':' + pad(min % 60));
            var clock = min === 24 * 60 ? '00:00' : value;
            var label = clock + ' (' + durationLabel(min - startMin) + ')';
            html += '<option value="' + value + '">' + label + '</option>';
            if (!selected && (min - startMin) >= duration) selected = value;
        }
        endEl.innerHTML = html;
        if (selected) endEl.value = selected;
        else if (endEl.options.length) endEl.selectedIndex = endEl.options.length - 1;
        keptDuration = currentDuration();
    }

    startEl.addEventListener('change', rebuildEnd);
    endEl.addEventListener('change', function () {
        keptDuration = currentDuration();
    });
})();
