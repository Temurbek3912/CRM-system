<?php
use App\Core\I18n;
use App\Core\Icon;
use App\Core\View;
/** @var array $product */
/** @var int $copies */
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <title><?= t('products.label_title') ?> — <?= View::e($product['model']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
        body { padding:24px; background:#f0f0f0; }
        .toolbar {
            display:flex; align-items:center; gap:10px; justify-content:center;
            margin-bottom:20px; flex-wrap:wrap;
        }
        .toolbar input { width:70px; padding:8px; text-align:center; }
        #labelsGrid { display:flex; flex-wrap:wrap; gap:10px; justify-content:center; }
        .label {
            background:#fff; border:1px dashed #ccc; padding:14px 18px;
            width:260px; text-align:center; font-family:var(--font-body);
        }
        .label .name { font-size:13px; margin-bottom:6px; font-weight:600; }
        .label .price { font-size:16px; font-weight:800; margin-top:6px; }
        @media print {
            body { background:#fff; padding:0; }
            .label { border:none; page-break-inside:avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <label style="margin:0;"><?= t('products.copies') ?>:</label>
        <input type="number" id="copyCount" min="1" max="50" value="<?= (int) $copies ?>">
        <button class="btn btn-primary" id="regenerateBtn"><?= Icon::svg('undo') ?> <?= t('common.refresh') ?></button>
        <button class="btn btn-primary" onclick="window.print()"><?= Icon::svg('printer') ?> <?= t('common.print') ?></button>
        <a href="/products" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('products.back_to_list') ?></a>
    </div>

    <div id="labelsGrid"></div>

<script src="/assets/js/barcode-render.js"></script>
<script>
    var product = { model: <?= json_encode($product['model']) ?>, barcode: <?= json_encode($product['barcode']) ?>, price: <?= json_encode(View::money($product['sale_price'])) ?> };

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

    renderLabels(<?= (int) $copies ?>);
    document.getElementById('regenerateBtn').addEventListener('click', function () {
        var n = Math.max(1, Math.min(50, Number(document.getElementById('copyCount').value) || 1));
        renderLabels(n);
    });
</script>
</body>
</html>
