<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $products */
/** @var string $location */
/** @var string $q */
/** @var int $categoryId */
/** @var string $stock */
/** @var string $view */
/** @var array $byLoc */
/** @var array $categories */
// Каждая кнопка — по своему праву (этап 7.8): создавать/менять, приход, перемещение, наклейки.
$canManage = Auth::can('products.manage');
$canReceive = Auth::can('products.receive');
$canMove = Auth::can('stock.move');
$canLabel = Auth::can('labels.print');
$filters = ['loc' => $location, 'q' => $q, 'cat' => $categoryId ?: '', 'stock' => $stock === 'all' ? '' : $stock];
$url = function (array $over) use ($filters): string {
    return '/products?' . http_build_query(array_filter(array_merge($filters, $over), fn ($v) => $v !== '' && $v !== null));
};
$filtered = $q !== '' || $categoryId > 0 || $stock !== 'all';
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.products') ?></h1>
        <p class="topbar-sub"><?= count($products) ?> <?= $location === 'shop' ? t('products.in_shop') : t('products.in_warehouse') ?></p>
    </div>
    <?php if ($canManage): ?>
    <div class="topbar-actions">
        <?php // «Категории» — вкладка раздела «Товары» над страницей (этап 7.2). ?>
        <a href="/products/create" class="btn btn-primary"><?= Icon::svg('plus') ?> <?= t('products.add') ?></a>
    </div>
    <?php endif; ?>
</div>

<div class="toolbar">
    <nav class="segmented" aria-label="<?= t('products.where_now') ?>">
        <a href="<?= View::e($url(['loc' => 'shop'])) ?>"<?= $location === 'shop' ? ' class="active" aria-current="page"' : '' ?>><?= t('products.loc_shop') ?> <span class="count"><?= (int) $byLoc['shop'] ?></span></a>
        <a href="<?= View::e($url(['loc' => 'warehouse'])) ?>"<?= $location === 'warehouse' ? ' class="active" aria-current="page"' : '' ?>><?= t('products.loc_warehouse') ?> <span class="count"><?= (int) $byLoc['warehouse'] ?></span></a>
    </nav>
    <form method="get" action="/products" class="toolbar-form" role="search">
        <input type="hidden" name="loc" value="<?= View::e($location) ?>">
        <div class="search-field">
            <?= Icon::svg('search') ?>
            <input type="search" name="q" value="<?= View::e($q) ?>" placeholder="<?= t('products.search_placeholder') ?>" aria-label="<?= t('products.search_placeholder') ?>">
        </div>
        <select name="cat" data-autosubmit aria-label="<?= t('products.category') ?>">
            <option value=""><?= t('products.all_categories') ?></option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $categoryId ? ' selected' : '' ?>><?= View::e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="stock" data-autosubmit aria-label="<?= t('products.stock_filter') ?>">
            <option value=""><?= t('products.stock_all') ?></option>
            <option value="low"<?= $stock === 'low' ? ' selected' : '' ?>><?= t('products.stock_low') ?></option>
            <option value="out"<?= $stock === 'out' ? ' selected' : '' ?>><?= t('products.stock_out') ?></option>
        </select>
        <?php if ($filtered): ?><a href="<?= View::e('/products?loc=' . $location) ?>" class="btn btn-ghost btn-sm"><?= t('products.reset_filters') ?></a><?php endif; ?>
    </form>
    <nav class="segmented view-toggle" aria-label="<?= t('products.view') ?>">
        <a href="<?= View::e($url(['view' => 'table'])) ?>"<?= $view === 'table' ? ' class="active" aria-current="true"' : '' ?> aria-label="<?= t('products.view_table') ?>" title="<?= t('products.view_table') ?>"><?= Icon::svg('menu') ?></a>
        <a href="<?= View::e($url(['view' => 'grid'])) ?>"<?= $view === 'grid' ? ' class="active" aria-current="true"' : '' ?> aria-label="<?= t('products.view_grid') ?>" title="<?= t('products.view_grid') ?>"><?= Icon::svg('box') ?></a>
    </nav>
</div>

<?php if (!$products): ?>
    <div class="card">
        <?php if ($filtered): ?>
            <?= View::emptyState('search', t('products.nothing_found'), '/products?loc=' . $location, null) ?>
        <?php else: ?>
            <?= View::emptyState('box', $location === 'shop' ? t('products.empty_shop') : t('products.empty_warehouse'), $canManage ? '/products/create' : null, $canManage ? t('products.add_first') : null) ?>
        <?php endif; ?>
    </div>
<?php elseif ($view === 'table'): ?>
    <div class="card card-flush">
        <div class="table-scroll">
        <table class="data dense stack-sm product-table" data-sortable>
            <thead>
                <tr>
                    <th data-sort="text"><?= t('common.product') ?></th>
                    <th data-sort="text"><?= t('products.category') ?></th>
                    <th data-sort="num" class="num"><?= t('products.sale_price') ?></th>
                    <th data-sort="num" class="num"><?= t('products.stock_col') ?></th>
                    <th><span class="sr-only"><?= t('common.actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($products as $p): ?>
                <?php
                $qty = (int) $p['qty_in_stock'];
                $tone = $qty <= 0 ? 'danger' : ($qty <= (int) $p['min_stock_alert'] ? 'warning' : 'success');
                ?>
                <tr>
                    <td data-sort-value="<?= View::e($p['model']) ?>">
                        <div class="product-cell">
                            <?php if (!empty($p['photo'])): ?>
                                <img class="thumb" src="<?= View::e($p['photo']) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span class="thumb" style="background:<?= View::avatarGradient($p['model']) ?>;" aria-hidden="true"><?= View::initials($p['model'], 2) ?></span>
                            <?php endif; ?>
                            <span>
                                <?php if ($canManage): ?><a href="/products/<?= (int) $p['id'] ?>/edit"><strong><?= View::e($p['model']) ?></strong></a><?php else: ?><strong><?= View::e($p['model']) ?></strong><?php endif; ?>
                                <span class="sub"><?= View::e($p['barcode'] ?: '—') ?></span>
                            </span>
                        </div>
                    </td>
                    <td><?= !empty($p['category_name']) ? View::e($p['category_name']) : '<span class="muted">' . t('products.no_category') . '</span>' ?></td>
                    <td class="num" data-sort-value="<?= (float) $p['sale_price'] ?>"><strong><?= View::money($p['sale_price']) ?></strong></td>
                    <td class="num" data-sort-value="<?= $qty ?>"><span class="badge <?= $tone ?>"><?= $qty ?> <?= t('common.pcs_short') ?></span></td>
                    <td class="row-actions">
                        <details class="action-menu">
                            <summary aria-label="<?= t('common.actions') ?>: <?= View::e($p['model']) ?>"><?= Icon::svg('more') ?></summary>
                            <div class="menu">
                                <button type="button" data-show-barcode="<?= View::e($p['barcode'] ?? '') ?>" data-name="<?= View::e($p['model']) ?>"><?= Icon::svg('barcode') ?> <?= t('products.show_barcode') ?></button>
                                <?php if ($canManage): ?>
                                    <a href="/products/<?= (int) $p['id'] ?>/edit"><?= Icon::svg('edit') ?> <?= t('common.edit') ?></a>
                                <?php endif; ?>
                                <?php if ($canReceive): ?>
                                    <a href="/products/<?= (int) $p['id'] ?>/receive"><?= Icon::svg('package-down') ?> <?= t('products.receive_title') ?></a>
                                <?php endif; ?>
                                <?php if ($canLabel): ?>
                                    <a href="/products/<?= (int) $p['id'] ?>/barcode" target="_blank"><?= Icon::svg('printer') ?> <?= t('products.print_label') ?></a>
                                <?php endif; ?>
                                <?php if ($canMove): ?>
                                    <form method="post" action="/products/<?= (int) $p['id'] ?>/move">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="redirect" value="<?= View::e($url([])) ?>">
                                        <button type="submit"><?= Icon::svg('swap') ?> <?= $location === 'shop' ? t('products.move_home') : t('products.move_shop') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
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
                        data-show-barcode="<?= View::e($p['barcode'] ?? '') ?>" data-name="<?= View::e($p['model']) ?>"
                        title="<?= t('products.show_barcode') ?>" aria-label="<?= t('products.show_barcode') ?>">
                    <?= Icon::svg('barcode') ?>
                </button>
                <div class="body">
                    <div class="name"><?= View::e($p['model']) ?></div>
                    <?php if (!empty($p['category_name'])): ?><span class="badge neutral"><?= View::e($p['category_name']) ?></span><?php endif; ?>
                    <div class="price" style="margin-top:8px;"><?= View::money($p['sale_price']) ?></div>
                    <?php if (empty($p['category_name'])): ?><div class="stock-note"><?= t('overview.remaining') ?>: <?= (int)$p['qty_in_stock'] ?> <?= t('common.pcs_short') ?></div><?php endif; ?>
                </div>
                <?php if ($canManage || $canReceive || $canMove || $canLabel): ?>
                    <div class="card-footer">
                        <?php if ($canManage): ?><a href="/products/<?= (int)$p['id'] ?>/edit" class="foot-btn" title="<?= t('common.edit') ?>" aria-label="<?= t('common.edit') ?>"><?= Icon::svg('edit') ?></a><?php endif; ?>
                        <?php if ($canReceive): ?><a href="/products/<?= (int)$p['id'] ?>/receive" class="foot-btn" title="<?= t('products.receive_title') ?>" aria-label="<?= t('products.receive_title') ?>"><?= Icon::svg('package-down') ?></a><?php endif; ?>
                        <?php if ($canMove): ?>
                        <form method="post" action="/products/<?= (int)$p['id'] ?>/move" style="display:contents;">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="redirect" value="/products?loc=<?= View::e($location) ?>">
                            <button type="submit" class="foot-btn" title="<?= $location === 'shop' ? t('products.move_home') : t('products.move_shop') ?>" aria-label="<?= $location === 'shop' ? t('products.move_home') : t('products.move_shop') ?>"><?= Icon::svg('swap') ?></button>
                        </form>
                        <?php endif; ?>
                        <?php if ($canLabel): ?><a href="/products/<?= (int)$p['id'] ?>/barcode" target="_blank" class="foot-btn" title="<?= t('products.print_label') ?>" aria-label="<?= t('products.print_label') ?>"><?= Icon::svg('printer') ?></a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="modal-backdrop" id="barcodeModal" style="display:none;">
    <div class="modal-box">
        <button type="button" class="modal-close" aria-label="<?= t('common.close') ?>"><?= Icon::svg('x') ?></button>
        <h3 id="barcodeModalTitle"><?= t('products.barcode') ?></h3>
        <div class="barcode-box">
            <svg id="barcodeModalSvg"></svg>
            <div class="barcode-number" id="barcodeModalNumber"></div>
        </div>
    </div>
</div>

<script src="/assets/js/barcode-render.js"></script>
<?= View::data('products-data', ['productFallback' => t('common.product'), 'barcodeFail' => t('products.barcode_render_fail')]) ?>
<script src="/assets/js/pages/products-index.js"></script>
