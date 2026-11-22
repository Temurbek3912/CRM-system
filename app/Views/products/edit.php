<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $product */
/** @var array $categories */
/** @var array $errors */
?>
<div class="topbar">
    <div>
        <h1><?= t('products.edit_title') ?></h1>
        <p class="topbar-sub"><?= View::e($product['model']) ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/products" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('products.back_to_list') ?></a>
    </div>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
<?php endforeach; ?>

<div style="display:grid; grid-template-columns:1fr 320px; gap:1.5rem; align-items:start;">
    <div class="card">
        <form method="post" action="/products/<?= (int)$product['id'] ?>/update" enctype="multipart/form-data" id="productForm">
            <?= Csrf::field() ?>

            <div class="field">
                <label for="model"><?= t('products.model') ?></label>
                <input type="text" id="model" name="model" required value="<?= View::e($product['model']) ?>">
            </div>

            <div class="field">
                <label for="category_id"><?= t('products.category') ?></label>
                <select id="category_id" name="category_id">
                    <option value=""><?= t('products.no_category') ?></option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$product['category_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= View::e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="sizes"><?= t('gd.sizes_text') ?></label>
                <input type="text" id="sizes" name="sizes" maxlength="120" value="<?= View::e($product['sizes'] ?? '') ?>" placeholder="S, M, L">
                <p class="field-hint"><?= t('gd.sizes_text_hint') ?></p>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <?php if (\App\Core\Auth::can('products.view_cost')): // закупку видит только тот, кому выдано (этап 7.8) ?>
                <div class="field">
                    <label for="purchase_price"><?= t('products.purchase_price') ?></label>
                    <input type="text" inputmode="decimal" data-money id="purchase_price" name="purchase_price" value="<?= \App\Core\View::moneyInput($product['purchase_price']) ?>">
                </div>
                <?php endif; ?>
                <div class="field">
                    <label for="sale_price"><?= t('products.sale_price') ?></label>
                    <input type="text" inputmode="decimal" data-money data-money-min="0.01" id="sale_price" name="sale_price" required value="<?= \App\Core\View::moneyInput($product['sale_price']) ?>">
                </div>
            </div>

            <div class="field">
                <label for="min_stock_alert"><?= t('products.min_stock_alert') ?></label>
                <input type="number" id="min_stock_alert" name="min_stock_alert" min="0" value="<?= (int)$product['min_stock_alert'] ?>">
            </div>

            <label style="display:flex; align-items:center; gap:8px; font-size:14px; color:var(--ink); margin-bottom:1rem;">
                <input type="checkbox" name="is_active" style="width:auto;" <?= (int)$product['is_active'] === 1 ? 'checked' : '' ?>>
                <?= t('products.is_active') ?>
            </label>

            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('products.current_stock') ?>: <strong><?= (int)$product['qty_in_stock'] ?> <?= t('common.pcs_short') ?></strong> —
                <?= t('products.change_via') ?> <a href="/products/receive?add=<?= (int)$product['id'] ?>"><?= t('products.receive_title') ?></a>.
            </p>

            <button type="submit" class="btn btn-primary"><?= Icon::svg('check') ?> <?= t('common.save') ?></button>
            <a href="/products" class="btn btn-ghost"><?= t('common.cancel') ?></a>
        </form>
    </div>

    <div>
        <div class="card">
            <div class="section-title"><?= t('products.photo') ?></div>
            <?php if (!empty($product['photo'])): ?>
                <img src="<?= View::e($product['photo']) ?>" alt="" style="width:100%; aspect-ratio:1/1; border-radius:var(--radius-md); object-fit:cover; display:block; margin-bottom:10px;">
            <?php else: ?>
                <div style="width:100%; aspect-ratio:1/1; border-radius:var(--radius-md); margin-bottom:10px; background:<?= View::avatarGradient($product['model']) ?>; display:flex; align-items:center; justify-content:center; color:#fff; font-family:var(--font-display); font-weight:800; font-size:28px;">
                    <?= View::initials($product['model'], 2) ?>
                </div>
            <?php endif; ?>
            <input type="file" id="photo" name="photo" form="productForm" accept="image/jpeg,image/png,image/webp">
            <button type="button" id="webcamBtn" class="btn btn-ghost btn-block" style="margin-top:8px;">
                <?= Icon::svg('camera') ?> <?= t('products.take_photo') ?>
            </button>
            <div id="webcamPreview"></div>
        </div>

        <div class="card">
            <div class="section-title"><?= t('products.barcode') ?> <?= Icon::svg('barcode', '', 1.6) ?></div>
            <?php if (!empty($product['barcode'])): ?>
                <div class="barcode-box">
                    <svg id="barcodeSvg" data-barcode="<?= View::e($product['barcode'] ?? '') ?>" data-barcode-opts='{"width":2.2,"height":80,"displayValue":false,"margin":8}'></svg>
                    <div class="barcode-number"><?= View::e($product['barcode']) ?></div>
                </div>
                <p class="field-hint" style="text-align:center;"><?= t('products.barcode_scan_hint') ?></p>
                <a href="/products/<?= (int)$product['id'] ?>/barcode" target="_blank" class="btn btn-ghost btn-block" style="margin-top:8px;">
                    <?= Icon::svg('printer') ?> <?= t('products.print_labels') ?>
                </a>
            <?php else: ?>
                <p style="color:var(--ink-secondary); font-size:14px;"><?= t('products.no_barcode_yet') ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="/assets/js/barcode-render.js"></script>
<script src="/assets/js/webcam-capture.js"></script>
<script src="/assets/js/pages/product-form.js"></script>
