<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $categories */
?>
<div class="topbar">
    <div>
        <h1><?= t('categories.title') ?></h1>
        <p class="topbar-sub"><?= t('categories.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/products" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('products.back_to_list') ?></a>
    </div>
</div>

<div class="card" style="max-width:560px;">
    <?php if (!$categories): ?>
        <div class="empty-state">
            <div class="empty-icon"><?= Icon::svg('tag') ?></div>
            <p><?= t('categories.empty') ?></p>
        </div>
    <?php else: ?>
        <table class="data">
            <thead><tr><th><?= t('categories.name') ?></th><th><?= t('nav.products') ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td>
                        <form method="post" action="/categories/<?= (int)$c['id'] ?>/update" style="display:flex; gap:6px;">
                            <?= Csrf::field() ?>
                            <input type="text" name="name" value="<?= View::e($c['name']) ?>" aria-label="<?= t('categories.name') ?>" style="padding:8px 10px;">
                            <button type="submit" class="btn btn-ghost" style="padding:6px 10px;" aria-label="<?= t('common.save') ?>"><?= Icon::svg('check') ?></button>
                        </form>
                    </td>
                    <td><span class="badge neutral"><?= (int)$c['product_count'] ?></span></td>
                    <td>
                        <?php if ((int)$c['product_count'] === 0): ?>
                            <form method="post" action="/categories/<?= (int)$c['id'] ?>/delete" onsubmit="return confirm('<?= View::e(addslashes(t('categories.confirm_delete'))) ?>');">
                                <?= Csrf::field() ?>
                                <button type="submit" class="btn btn-danger-ghost" style="padding:6px 10px;" title="<?= t('common.delete') ?>" aria-label="<?= t('common.delete') ?>"><?= Icon::svg('trash') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card" style="max-width:420px;">
    <div class="section-title"><?= t('categories.new') ?></div>
    <form method="post" action="/categories" style="display:flex; gap:8px;">
        <?= Csrf::field() ?>
        <input type="text" name="name" placeholder="<?= t('categories.new_placeholder') ?>" aria-label="<?= t('categories.new_placeholder') ?>" required>
        <button type="submit" class="btn btn-primary"><?= Icon::svg('plus') ?> <?= t('common.add') ?></button>
    </form>
</div>
