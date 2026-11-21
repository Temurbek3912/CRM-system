<?php
use App\Core\Icon;
use App\Core\View;
/** @var array $sales */
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.sales') ?></h1>
        <p class="topbar-sub"><?= t('sales.list_subtitle') ?></p>
    </div>
    <?php if (\App\Core\Auth::can('sales.create')): ?><a href="/sales/create" class="btn btn-primary"><?= Icon::svg('cart') ?> <?= t('nav.new_sale') ?></a><?php endif; ?>
</div>
<?php if (\App\Core\Privacy::masked()) { require __DIR__ . '/../partials/privacy_veil.php'; return; } // скрыто (этап 7.3): списков с суммами нет в HTML ?>


<div class="card">
    <?php if (!$sales): ?>
        <div class="empty-state">
            <div class="empty-icon"><?= Icon::svg('receipt') ?></div>
            <p><?= t('sales.none_yet') ?></p>
            <?php if (\App\Core\Auth::can('sales.create')): ?><a href="/sales/create" class="btn btn-primary" style="margin-top:14px;"><?= Icon::svg('cart') ?> <?= t('sales.make_first') ?></a><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-scroll">
        <table class="data stack-sm">
            <thead><tr><th><?= t('sales.receipt') ?></th><th><?= t('common.date') ?></th><th><?= t('common.client') ?></th><th><?= t('sales.type') ?></th><th><?= t('common.amount') ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($sales as $s): ?>
                <tr data-href="/sales/<?= (int)$s['id'] ?>/receipt" style="cursor:pointer;">
                    <td><?= View::e($s['receipt_number']) ?></td>
                    <td><?= View::e($s['created_at']) ?></td>
                    <td><?= View::e($s['client_name'] ?? t('sales.no_client')) ?></td>
                    <td><?php
                        $typeLabels = ['installment' => t('sales.type_installment'), 'mixed' => t('sales.type_mixed'), 'cash' => t('sales.type_cash')];
                        echo $typeLabels[$s['sale_type']] ?? t('sales.type_cash');
                    ?></td>
                    <td><strong style="font-family:var(--font-display);"><?= View::money($s['total_amount']) ?></strong></td>
                    <td>
                        <?php if ($s['status'] === 'returned'): ?>
                            <span class="badge danger"><?= t('sales.status_returned') ?></span>
                        <?php elseif ($s['status'] === 'partially_returned'): ?>
                            <span class="badge warning"><?= t('sales.status_partial_return') ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
