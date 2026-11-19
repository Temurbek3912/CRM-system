<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $sale */
/** @var array $items */
/** @var array $errors */
?>
<div class="topbar">
    <h1><?= t('returns.by_receipt', ['receipt' => $sale['receipt_number']]) ?></h1>
    <a href="/sales/<?= (int)$sale['id'] ?>/receipt" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('returns.to_receipt') ?></a>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
<?php endforeach; ?>

<div class="card" style="max-width:560px;">
    <?php
    $available = array_filter($items, fn($it) => ((int)$it['quantity'] - (int)$it['already_returned']) > 0);
    ?>
    <?php if (!$available): ?>
        <div class="empty-state">
            <div class="empty-icon"><?= Icon::svg('undo') ?></div>
            <p><?= t('returns.all_returned') ?></p>
        </div>
    <?php else: ?>
        <form method="post" action="/sales/<?= (int)$sale['id'] ?>/return">
            <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>

            <div class="field">
                <label for="sale_item_id"><?= t('common.product') ?></label>
                <select id="sale_item_id" name="sale_item_id" required>
                    <?php foreach ($available as $it): ?>
                        <?php
                        $left = (int)$it['quantity'] - (int)$it['already_returned'];
                        $methodLabel = $it['payment_method'] === 'installment' ? t('sales.on_credit') : t('sales.cash_word');
                        ?>
                        <option value="<?= (int)$it['id'] ?>">
                            <?= View::e($it['model']) ?> (<?= $methodLabel ?>) — <?= t('returns.available_qty', ['qty' => $left]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="quantity"><?= t('sales.qty') ?></label>
                <input type="number" id="quantity" name="quantity" min="1" value="1" required>
            </div>

            <div class="field">
                <label for="reason"><?= t('returns.reason') ?></label>
                <input type="text" id="reason" name="reason" placeholder="<?= t('returns.reason_placeholder') ?>">
            </div>

            <div class="field">
                <label for="refund_method"><?= t('returns.refund_method') ?></label>
                <select id="refund_method" name="refund_method">
                    <option value="cash" <?= ($sale['cash_payment_method'] ?? 'cash') === 'cash' ? 'selected' : '' ?>><?= t('common.cash') ?></option>
                    <option value="card" <?= ($sale['cash_payment_method'] ?? '') === 'card' ? 'selected' : '' ?>><?= t('common.card') ?></option>
                </select>
                <p class="sub" style="font-size:12.5px;color:var(--ink-secondary);margin-top:4px;"><?= t('returns.refund_hint') ?></p>
            </div>

            <button type="submit" class="btn btn-primary btn-lg"><?= Icon::svg('undo') ?> <?= t('returns.submit') ?></button>
        </form>
    <?php endif; ?>
</div>
