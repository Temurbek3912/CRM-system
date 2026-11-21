<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $product */
/** @var array $errors */
?>
<div class="topbar"><h1><?= t('products.receive_title') ?></h1></div>

<div class="card" style="max-width:420px;">
    <div style="display:flex; align-items:center; gap:12px; margin-bottom:1.1rem; padding-bottom:1.1rem; border-bottom:1px solid var(--border);">
        <?php if (!empty($product['photo'])): ?>
            <img src="<?= View::e($product['photo']) ?>" alt="" style="width:52px;height:52px;border-radius:10px;object-fit:cover;">
        <?php else: ?>
            <div style="width:52px;height:52px;border-radius:10px;background:<?= View::avatarGradient($product['model']) ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-family:var(--font-display);"><?= View::initials($product['model'], 2) ?></div>
        <?php endif; ?>
        <div>
            <strong><?= View::e($product['model']) ?></strong><br>
            <span style="color:var(--ink-secondary); font-size:13px;"><?= t('products.current_stock') ?>: <?= (int)$product['qty_in_stock'] ?> <?= t('common.pcs_short') ?></span>
        </div>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="/products/<?= (int)$product['id'] ?>/receive">
        <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>

        <div class="field">
            <label for="qty"><?= t('products.qty_arrived') ?></label>
            <input type="number" id="qty" name="qty" min="1" value="1" required autofocus>
        </div>

        <?php if (\App\Core\Auth::can('products.view_cost')): // закупку видит только тот, кому выдано (этап 7.8) ?>
        <div class="field">
            <label for="purchase_price"><?= t('products.new_purchase_price') ?></label>
            <input type="text" inputmode="decimal" data-money id="purchase_price" name="purchase_price" placeholder="<?= \App\Core\View::moneyInput($product['purchase_price']) ?>">
            <p class="field-hint"><?= t('products.purchase_price_hint') ?></p>
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary btn-lg"><?= Icon::svg('package-down') ?> <?= t('products.receive_submit') ?></button>
        <a href="/products" class="btn btn-ghost"><?= t('common.cancel') ?></a>
    </form>
</div>
