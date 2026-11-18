/** Отчёты: быстрые периоды (7/30/90 дней). */
(function () {
    var presets = document.getElementById('rangePresets');
    if (!presets) { return; }
    presets.addEventListener('click', function (e) {
        var a = e.target.closest('a');
        if (!a) { return; }
        e.preventDefault();
        var days = Number(a.dataset.days);
        var to = new Date();
        var from = new Date();
        from.setDate(from.getDate() - days);
        var fmt = function (d) { return d.toISOString().slice(0, 10); };
        document.getElementById('from').value = fmt(from);
        document.getElementById('to').value = fmt(to);
        document.querySelector('form[action="/reports"]').submit();
    });
})();
