<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $plans */
/** @var string $filter */
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.debts') ?></h1>
        <p class="topbar-sub"><?= t('debts.subtitle') ?></p>
    </div>
</div>

<div class="pill-toggle" style="margin-bottom:18px;">
    <a href="/debts?status=active_overdue" class="<?= $filter === 'active_overdue' ? 'active' : '' ?>"><?= t('debts.filter_active') ?></a>
    <a href="/debts?status=overdue" class="<?= $filter === 'overdue' ? 'active' : '' ?>"><?= t('status.overdue') ?></a>
    <a href="/debts?status=paid" class="<?= $filter === 'paid' ? 'active' : '' ?>"><?= t('debts.filter_paid') ?></a>
</div>

<div class="card">
    <?php if (!$plans): ?>
        <div class="empty-state">
            <div class="empty-icon"><?= Icon::svg('wallet') ?></div>
            <p><?= t('debts.nothing_found') ?></p>
        </div>
    <?php else: ?>
        <div class="table-scroll">
        <table class="data stack-sm">
            <thead>
                <tr><th><?= t('common.client') ?></th><th><?= t('debts.status') ?></th><th><?= t('debts.start') ?></th><th><?= t('debts.next_payment') ?></th><th><?= t('common.amount') ?></th><th><?= t('overview.remaining') ?></th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($plans as $p): ?>
                <tr>
                    <td><a href="/clients/<?= (int)$p['client_id'] ?>"><?= View::e($p['full_name']) ?></a></td>
                    <td>
                        <?php if ($p['status'] === 'overdue'): ?>
                            <span class="badge danger"><?= t('status.overdue') ?></span>
                        <?php elseif ($p['status'] === 'paid'): ?>
                            <span class="badge success"><?= t('status.paid') ?></span>
                        <?php else: ?>
                            <span class="badge warning"><?= t('status.active') ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= View::e($p['start_date']) ?></td>
                    <td>
                        <?php if (!empty($p['next_due_date']) && in_array($p['status'], ['active', 'overdue'], true)): ?>
                            <?= View::e(date('d.m.Y', strtotime($p['next_due_date']))) ?> · <?= View::money($p['next_due_amount']) ?>
                            <?php if ((int)$p['overdue_count'] > 0): ?>
                                <div class="sub" style="color:var(--danger);font-size:12.5px;"><?= t('debts.overdue_info', ['count' => (int)$p['overdue_count'], 'days' => (int)$p['days_overdue']]) ?></div>
                            <?php endif; ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td><?= View::money($p['total_amount']) ?></td>
                    <td><strong style="font-family:var(--font-display);"><?= View::money($p['remaining']) ?></strong></td>
                    <td>
                        <?php if (in_array($p['status'], ['active', 'overdue'], true) && (float)$p['remaining'] > 0): ?>
                            <form method="post" action="/debts/<?= (int)$p['id'] ?>/pay" class="pay-form">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="redirect" value="/debts?status=<?= View::e($filter) ?>">
                                <input type="number" name="amount" placeholder="<?= t('debts.amount_placeholder') ?>" aria-label="<?= t('debts.amount_placeholder') ?>" min="1" step="any" required>
                                <select name="payment_method" aria-label="<?= t('sales.payment_method_label') ?>">
                                    <option value="cash"><?= t('common.cash_short') ?></option>
                                    <option value="card"><?= t('common.card') ?></option>
                                </select>
                                <button type="submit" class="btn btn-accent"><?= t('debts.accept') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($_GET['paid_plan']) && ctype_digit((string) $_GET['paid_plan'])): ?>
<script>
    fetch('/debts/<?= (int) $_GET['paid_plan'] ?>/notify-payment', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: '<?= Csrf::token() ?>' }) }).catch(function () {});
</script>
<?php endif; ?>
