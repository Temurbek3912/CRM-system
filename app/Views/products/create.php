<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $categories */
/** @var array $errors */
?>
<div class="topbar">
    <div>
        <h1><?= t('products.new_title') ?></h1>
        <p class="topbar-sub"><?= t('products.new_sub') ?></p>
    </div>
</div>

<div class="card" style="max-width:520px;">
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="/products" enctype="multipart/form-data">
        <?= Csrf::field() ?>

        <div class="field">
            <label for="model"><?= t('products.model') ?></label>
            <input type="text" id="model" name="model" placeholder="<?= t('products.model_placeholder') ?>" required value="<?= View::e($_POST['model'] ?? '') ?>">
        </div>

        <div class="field">
            <label for="photo"><?= t('products.photo_optional') ?></label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            <button type="button" id="webcamBtn" class="btn btn-ghost" style="margin-top:8px;">
                <?= Icon::svg('camera') ?> <?= t('products.take_photo') ?>
            </button>
            <div id="webcamPreview"></div>
        </div>

        <div class="field">
            <label for="category_id"><?= t('products.category') ?></label>
            <select id="category_id" name="category_id">
                <option value=""><?= t('products.no_category') ?></option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= View::e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="purchase_price"><?= t('products.purchase_price') ?></label>
                <input type="number" id="purchase_price" name="purchase_price" min="0" step="any">
            </div>
            <div class="field">
                <label for="sale_price"><?= t('products.sale_price') ?></label>
                <input type="number" id="sale_price" name="sale_price" min="0" step="any" required>
            </div>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="qty_in_stock"><?= t('products.qty_in_stock') ?></label>
                <input type="number" id="qty_in_stock" name="qty_in_stock" min="0" value="1">
            </div>
            <div class="field">
                <label for="min_stock_alert"><?= t('products.min_stock_alert') ?></label>
                <input type="number" id="min_stock_alert" name="min_stock_alert" min="0" value="2">
            </div>
        </div>

        <div class="field">
            <label><?= t('products.where_now') ?></label>
            <div class="pill-toggle" id="locToggle" style="display:inline-flex;">
                <a href="#" data-value="shop" class="active"><?= t('products.loc_shop') ?></a>
                <a href="#" data-value="warehouse"><?= t('products.loc_warehouse') ?></a>
            </div>
            <input type="hidden" name="location" id="locationInput" value="shop">
        </div>

        <p class="field-hint" style="display:flex; align-items:center; gap:6px; font-size:13px;">
            <?= Icon::svg('barcode', '', 1.6) ?> <?= t('products.barcode_hint') ?>
        </p>

        <button type="submit" class="btn btn-primary btn-lg"><?= Icon::svg('check') ?> <?= t('products.save_and_get_barcode') ?></button>
    </form>
</div>

<script src="/assets/js/webcam-capture.js"></script>
<script>
initWebcamCapture('photo', 'webcamBtn', 'webcamPreview');
(function () {
    var toggle = document.getElementById('locToggle');
    var input = document.getElementById('locationInput');
    toggle.addEventListener('click', function (e) {
        var a = e.target.closest('a');
        if (!a) return;
        e.preventDefault();
        toggle.querySelectorAll('a').forEach(function (el) { el.classList.remove('active'); });
        a.classList.add('active');
        input.value = a.dataset.value;
    });
})();
</script>
