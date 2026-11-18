/** Отчёты: быстрые периоды (7/30/90 дней) и график денег по дням (данные — #reports-data, рисует chart-render.js). */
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

(function () {
    var el = document.getElementById('reports-data');
    if (!el || !window.renderComparisonChart) { return; }
    var D = {};
    try { D = JSON.parse(el.textContent) || {}; } catch (e) { return; }
    var fmt = function (v, short) {
        var n = Number(v);
        if (short && Math.abs(n) >= 1000000) { return (Math.round(n / 100000) / 10) + 'M'; }
        if (short && Math.abs(n) >= 1000) { return Math.round(n / 1000) + 'k'; }
        return (window.QP && QP.formatMoney ? QP.formatMoney(n) : n.toLocaleString('ru-RU')) + ' ' + (D.currency || '');
    };
    window.renderComparisonChart('cashChart', D.chart, { colors: ['#6d2c5e', '#c17a3a'], seriesNames: D.seriesNames, formatValue: fmt });
})();
