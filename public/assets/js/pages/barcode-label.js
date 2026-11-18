/** Печать этикеток со штрихкодом (products/barcode_label.php). Данные — #label-data. */
(function () {
    var product = JSON.parse(document.getElementById('label-data').textContent);

    function esc(s) {
        var div = document.createElement('div');
        div.textContent = String(s == null ? '' : s);
        return div.innerHTML;
    }

    function renderLabels(count) {
        var grid = document.getElementById('labelsGrid');
        grid.innerHTML = '';
        for (var i = 0; i < count; i++) {
            var div = document.createElement('div');
            div.className = 'label';
            var svgId = 'barcode_' + i;
            div.innerHTML = '<div class="name">' + esc(product.model) + '</div><svg id="' + svgId + '"></svg><div class="price">' + esc(product.price) + '</div>';
            grid.appendChild(div);
            JsBarcode('#' + svgId, product.barcode, { format: 'EAN13', width: 2, height: 55, fontSize: 13, margin: 4 });
        }
    }

    renderLabels(product.copies);
    document.getElementById('regenerateBtn').addEventListener('click', function () {
        var n = Math.max(1, Math.min(50, Number(document.getElementById('copyCount').value) || 1));
        renderLabels(n);
    });
})();
