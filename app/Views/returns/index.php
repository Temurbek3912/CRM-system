<?php
use App\Core\Icon;
use App\Core\View;
/** @var array $returns */

$totalValue = array_sum(array_column($returns, 'return_value'));
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.returns') ?></h1>
        <p class="topbar-sub"><?= t('returns.subtitle') ?></p>
    </div>
</div>
<?php if (\App\Core\Privacy::masked()) { require __DIR__ . '/../partials/privacy_veil.php'; return; } // скрыто (этап 7.3): списков с суммами нет в HTML ?>


<?php if ($returns): ?>
<div class="metric-grid" style="grid-template-columns:repeat(auto-fit, minmax(190px,1fr)); max-width:420px;">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('undo', '', 1.6) ?> <?= t('reports.returned_amount') ?></div>
        <div class="value danger"><?= View::money($totalValue) ?></div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <?php if (!$returns): ?>
        <div class="empty-state">
            <div class="empty-icon"><?= Icon::svg('undo') ?></div>
            <p><?= t('returns.none_yet') ?></p>
        </div>
    <?php else: ?>
        <div class="table-scroll">
        <table class="data stack-sm">
            <thead>
                <tr><th><?= t('common.product') ?></th><th><?= t('sales.qty') ?></th><th><?= t('common.amount') ?></th><th><?= t('returns.money') ?></th><th><?= t('sales.receipt') ?></th><th><?= t('common.client') ?></th><th><?= t('returns.reason') ?></th><th><?= t('returns.processed_by') ?></th><th><?= t('common.date') ?></th></tr>
            </thead>
            <tbody>
            <?php foreach ($returns as $r): ?>
                <tr>
                    <td>
                        <div style="display:flex; align-items:center; gap:10px;">
                            <?php if (!empty($r['photo'])): ?>
                                <img src="<?= View::e($r['photo']) ?>" alt="" style="width:34px;height:34px;border-radius:8px;object-fit:cover;flex-shrink:0;">
                            <?php else: ?>
                                <div style="width:34px;height:34px;border-radius:8px;background:<?= View::avatarGradient($r['model']) ?>;flex-shrink:0;"></div>
                            <?php endif; ?>
                            <?= View::e($r['model']) ?>
                        </div>
                    </td>
                    <td><?= (int)$r['quantity'] ?> <?= t('common.pcs_short') ?></td>
                    <td><?= View::money($r['return_value']) ?></td>
                    <td style="font-size:13px;">
                        <?php if ((float)$r['debt_credit'] > 0): ?><div><?= t('returns.debt_credit_short') ?>: <?= View::money($r['debt_credit']) ?></div><?php endif; ?>
                        <?php if ((float)$r['refund_amount'] > 0): ?><div><?= t('returns.refund_short') ?>: <?= View::money($r['refund_amount']) ?> (<?= $r['refund_method'] === 'card' ? t('common.card') : t('common.cash') ?>)</div><?php endif; ?>
                    </td>
                    <td><a href="/sales/<?= (int)$r['sale_id'] ?>/receipt"><?= View::e($r['receipt_number']) ?></a></td>
                    <td><?= View::e($r['client_name'] ?? '—') ?></td>
                    <td style="color:var(--ink-secondary);"><?= View::e($r['reason'] ?: '—') ?></td>
                    <td><?= View::e($r['user_name'] ?? '—') ?></td>
                    <td style="white-space:nowrap; color:var(--ink-secondary); font-size:13px;"><?= View::e($r['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
