/**
 * Печать этикеток со штрихкодом (products/barcode_label.php). Данные — #label-data: {items: [{model, barcode, price,
 * copies}]} — один товар (поле «Копий» меняет число) или весь приход (этап 7.6: на каждый товар — сколько пришло).
 */
(function () {
    var data = JSON.parse(document.getElementById('label-data').textContent);
    var items = data.items || [];

    function esc(s) {
        var div = document.createElement('div');
        div.textContent = String(s == null ? '' : s);
        return div.innerHTML;
    }

    function renderLabels(list) {
        var grid = document.getElementById('labelsGrid');
        grid.innerHTML = '';
        var k = 0;
        list.forEach(function (p) {
            for (var i = 0; i < p.copies; i++) {
                var div = document.createElement('div');
                div.className = 'label';
                var svgId = 'barcode_' + (k++);
                div.innerHTML = '<div class="name">' + esc(p.model) + '</div><svg id="' + svgId + '"></svg><div class="price">' + esc(p.price) + '</div>';
                grid.appendChild(div);
                JsBarcode('#' + svgId, p.barcode, { format: 'EAN13', width: 2, height: 55, fontSize: 13, margin: 4 });
            }
        });
    }

    renderLabels(items);
    var again = document.getElementById('regenerateBtn');
    if (again && items.length === 1) {
        again.addEventListener('click', function () {
            items[0].copies = Math.max(1, Math.min(50, Number(document.getElementById('copyCount').value) || 1));
            renderLabels(items);
        });
    }
})();
