<?php
/**
 * Раздел «Штрихкоды» (этап 7.2): найти товар → «Печать наклейки» (страница наклейки с выбором числа копий).
 * Плитки, шаги 1-2-3, лента 50 × 30 и печать нескольких товаров сразу — пункт 7.11.
 */
use App\Core\Icon;
use App\Core\View;
/** @var array $products */
/** @var string $q */
?>
<div class="ui-ph c-codes">
    <h1><?= t('ui.barcodes') ?></h1>
    <p><?= t('barcodes.sub') ?></p>
</div>

<form method="get" action="/barcodes" class="search-field ui-barcodes__search" role="search">
    <?= Icon::svg('search') ?>
    <input type="search" name="q" value="<?= View::e($q) ?>" placeholder="<?= t('barcodes.search') ?>" aria-label="<?= t('barcodes.search') ?>" autocomplete="off">
</form>

<?php if ($products === []): ?>
    <?= $q !== '' ? View::emptyState('search', t('barcodes.nothing'), null, null) : View::emptyState('barcode', t('barcodes.empty'), null, null) ?>
<?php else: ?>
    <ul class="ui-barcodes" role="list">
        <?php foreach ($products as $p): ?>
            <li class="ui-card ui-barcodes__item">
                <span class="ui-barcodes__ico c-codes"><?= Icon::svg('barcode') ?></span>
                <span class="ui-barcodes__t">
                    <b><?= View::e($p['model']) ?></b>
                    <small>
                        <?= $p['barcode'] !== null && $p['barcode'] !== '' ? '<span class="num">' . View::e($p['barcode']) . '</span>' : t('barcodes.no_code') ?>
                        <?php if (!empty($p['category_name'])): ?> · <?= View::e($p['category_name']) ?><?php endif; ?>
                        <?php if ((int) $p['wh_qty'] > 0): ?> · <?= t('gd.wh_note', ['n' => (int) $p['wh_qty']]) ?><?php endif; ?>
                    </small>
                </span>
                <span class="ui-barcodes__price money"><?= View::money($p['sale_price']) ?></span>
                <span class="ui-chip ui-chip--sm <?= (float) $p['qty_in_stock'] > 0 ? 'ui-chip--info' : 'ui-chip--bad' ?>"><?= t('barcodes.in_stock', ['n' => (int) $p['qty_in_stock']]) ?></span>
                <a class="ui-btn ui-btn--sm" href="/products/<?= (int) $p['id'] ?>/barcode"><?= Icon::svg('printer') ?> <?= t('products.print_label') ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
