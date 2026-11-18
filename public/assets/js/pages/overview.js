/** «Доходы»: график сравнения прибыли и долга с переключением периода. Данные — #overview-data. */
(function () {
    var D = JSON.parse(document.getElementById('overview-data').textContent);
    var fmt = function (v, short) {
        var n = Number(v);
        if (short && Math.abs(n) >= 1000) { return Math.round(n / 1000) + 'k'; }
        return n.toLocaleString('ru-RU') + ' ' + D.currency;
    };

    var chart = renderComparisonChart('cmpChart', D.chart, {
        colors: ['#6d2c5e', '#c17a3a'],
        seriesNames: D.seriesNames,
        formatValue: fmt
    });

    document.getElementById('periodBtns').addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-period]');
        if (!btn || !chart) { return; }
        fetch('/dashboard/chart-data?period=' + encodeURIComponent(btn.dataset.period))
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (data) { chart.update(data); })
            .catch(function () { /* график остаётся прежним — это не критично */ });
    });
})();
