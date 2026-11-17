<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $products */
/** @var string $location */
$canManage = in_array(Auth::role(), ['owner', 'manager'], true);
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.products') ?></h1>
        <p class="topbar-sub"><?= count($products) ?> <?= $location === 'shop' ? t('products.in_shop') : t('products.in_warehouse') ?></p>
    </div>
    <?php if ($canManage): ?>
    <div class="topbar-actions">
        <a href="/categories" class="btn btn-ghost"><?= Icon::svg('tag') ?> <?= t('products.categories') ?></a>
        <a href="/products/create" class="btn btn-primary"><?= Icon::svg('plus') ?> <?= t('products.add') ?></a>
    </div>
    <?php endif; ?>
</div>

<div class="pill-toggle" style="margin-bottom:18px;">
    <a href="/products?loc=shop" class="<?= $location === 'shop' ? 'active' : '' ?>"><?= t('products.loc_shop') ?></a>
    <a href="/products?loc=warehouse" class="<?= $location === 'warehouse' ? 'active' : '' ?>"><?= t('products.loc_warehouse') ?></a>
</div>

<?php if (!$products): ?>
    <div class="card empty-state">
        <div class="empty-icon"><?= Icon::svg('box') ?></div>
        <p><?= $location === 'shop' ? t('products.empty_shop') : t('products.empty_warehouse') ?></p>
        <?php if ($canManage): ?><a href="/products/create" class="btn btn-primary" style="margin-top:14px;"><?= Icon::svg('plus') ?> <?= t('products.add') ?></a><?php endif; ?>
    </div>
<?php else: ?>
    <div class="product-grid">
        <?php foreach ($products as $p): ?>
            <div class="product-card">
                <?php $photoInner = '<div class="photo-wrap">'
                    . (!empty($p['photo'])
                        ? '<img src="' . View::e($p['photo']) . '" alt="' . View::e($p['model']) . '">'
                        : '<div class="photo-fallback" style="background:' . View::avatarGradient($p['model']) . ';">' . View::initials($p['model'], 2) . '</div>')
                    . ((int)$p['qty_in_stock'] <= (int)$p['min_stock_alert'] ? '<span class="stock-chip">' . (int)$p['qty_in_stock'] . ' ' . t('common.pcs_short') . '</span>' : '')
                    . '</div>'; ?>
                <?php if ($canManage): ?>
                    <a href="/products/<?= (int)$p['id'] ?>/edit" style="display:block; color:inherit;"><?= $photoInner ?></a>
                <?php else: ?>
                    <?= $photoInner ?>
                <?php endif; ?>
                <button type="button" class="photo-icon-btn" style="top:8px; left:8px;"
                        onclick="showBarcode('<?= View::e($p['barcode'] ?? '') ?>', '<?= View::e($p['model']) ?>')"
                        title="<?= t('products.show_barcode') ?>" aria-label="<?= t('products.show_barcode') ?>">
                    <?= Icon::svg('barcode') ?>
                </button>
                <div class="body">
                    <div class="name"><?= View::e($p['model']) ?></div>
                    <?php if (!empty($p['category_name'])): ?><span class="badge neutral"><?= View::e($p['category_name']) ?></span><?php endif; ?>
                    <div class="price" style="margin-top:8px;"><?= View::money($p['sale_price']) ?></div>
                    <?php if (empty($p['category_name'])): ?><div class="stock-note"><?= t('overview.remaining') ?>: <?= (int)$p['qty_in_stock'] ?> <?= t('common.pcs_short') ?></div><?php endif; ?>
                </div>
                <?php if ($canManage): ?>
                    <div class="card-footer">
                        <a href="/products/<?= (int)$p['id'] ?>/edit" class="foot-btn" title="<?= t('common.edit') ?>" aria-label="<?= t('common.edit') ?>"><?= Icon::svg('edit') ?></a>
                        <a href="/products/<?= (int)$p['id'] ?>/receive" class="foot-btn" title="<?= t('products.receive_title') ?>" aria-label="<?= t('products.receive_title') ?>"><?= Icon::svg('package-down') ?></a>
                        <form method="post" action="/products/<?= (int)$p['id'] ?>/move" style="display:contents;">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="redirect" value="/products?loc=<?= View::e($location) ?>">
                            <button type="submit" class="foot-btn" title="<?= $location === 'shop' ? t('products.move_home') : t('products.move_shop') ?>" aria-label="<?= $location === 'shop' ? t('products.move_home') : t('products.move_shop') ?>"><?= Icon::svg('swap') ?></button>
                        </form>
                        <a href="/products/<?= (int)$p['id'] ?>/barcode" target="_blank" class="foot-btn" title="<?= t('products.print_label') ?>" aria-label="<?= t('products.print_label') ?>"><?= Icon::svg('printer') ?></a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="modal-backdrop" id="barcodeModal" style="display:none;" onclick="if(event.target===this) closeBarcode();">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeBarcode()" aria-label="<?= t('common.close') ?>"><?= Icon::svg('x') ?></button>
        <h3 id="barcodeModalTitle"><?= t('products.barcode') ?></h3>
        <div class="barcode-box">
            <svg id="barcodeModalSvg"></svg>
            <div class="barcode-number" id="barcodeModalNumber"></div>
        </div>
    </div>
</div>

<script src="/assets/js/barcode-render.js"></script>
<script>
var msgProductFallback = <?= json_encode(t('common.product')) ?>;
var msgBarcodeFail = <?= json_encode(t('products.barcode_render_fail')) ?>;
function showBarcode(code, name) {
    var modal = document.getElementById('barcodeModal');
    document.getElementById('barcodeModalTitle').textContent = name || msgProductFallback;
    document.getElementById('barcodeModalNumber').textContent = code || '';
    modal.style.display = 'flex';
    if (code) {
        try {
            JsBarcode('#barcodeModalSvg', code, { format: 'EAN13', width: 2, height: 70, displayValue: false, margin: 6 });
        } catch (e) {
            document.getElementById('barcodeModalNumber').textContent = code + ' (' + msgBarcodeFail + ')';
        }
    }
}
function closeBarcode() {
    document.getElementById('barcodeModal').style.display = 'none';
}
</script>
