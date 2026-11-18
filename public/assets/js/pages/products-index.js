/** Список товаров: окно со штрихкодом (products/index.php). Тексты — #products-data. */
(function () {
    var MSG = JSON.parse(document.getElementById('products-data').textContent);
    var modal = document.getElementById('barcodeModal');
    if (!modal) { return; }

    function showBarcode(code, name) {
        document.getElementById('barcodeModalTitle').textContent = name || MSG.productFallback;
        document.getElementById('barcodeModalNumber').textContent = code || '';
        modal.style.display = 'flex';
        if (code) {
            try {
                JsBarcode('#barcodeModalSvg', code, { format: 'EAN13', width: 2, height: 70, displayValue: false, margin: 6 });
            } catch (e) {
                document.getElementById('barcodeModalNumber').textContent = code + ' (' + MSG.barcodeFail + ')';
            }
        }
    }
    function closeBarcode() { modal.style.display = 'none'; }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-show-barcode]');
        if (btn) { showBarcode(btn.getAttribute('data-show-barcode'), btn.getAttribute('data-name')); }
    });
    modal.addEventListener('click', function (e) { if (e.target === modal) { closeBarcode(); } });
    modal.querySelector('.modal-close').addEventListener('click', closeBarcode);
})();
