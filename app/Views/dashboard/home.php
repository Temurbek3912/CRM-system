<?php
use App\Core\Auth;
use App\Core\Icon;
use App\Core\View;
/** @var bool $isCashier */
/** @var array $today */
/** @var array|null $yesterday */
/** @var array $cash */
/** @var array $dueTotals */
/** @var array $dueList */
/** @var array $recent */
/** @var array $lowStock */

$hour = (int) date('G');
if ($hour < 6) {
    $greeting = t('greeting.night');
} elseif ($hour < 12) {
    $greeting = t('greeting.morning');
} elseif ($hour < 18) {
    $greeting = t('greeting.day');
} else {
    $greeting = t('greeting.evening');
}
$firstName = trim(explode(' ', Auth::fullName() ?? '')[0] ?? '');
$dateLabel = t('weekday.' . (int) date('N')) . ', ' . (int) date('j') . ' ' . t('month.' . (int) date('n'));
$canReports = Auth::can('reports.view');
?>
<div class="day-head">
    <div class="day-title">
        <div class="eyebrow"><?= View::e($dateLabel) ?> · <?= $greeting ?><?= $firstName !== '' ? ', ' . View::e($firstName) : '' ?></div>
        <h1><?= t('home.title') ?></h1>
    </div>
    <button type="button" class="global-search-trigger" data-open-search aria-keyshortcuts="Control+K">
        <?= Icon::svg('search') ?> <span><?= t('search.placeholder') ?></span> <kbd>Ctrl K</kbd>
    </button>
</div>

<div class="metric-grid metric-grid-compact">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('receipt') ?> <?= t('home.sales_today') ?></div>
        <div class="value"><?= View::money($today['total']) ?></div>
        <div class="metric-sub">
            <?= t('home.receipts_count', ['count' => (int) $today['cnt']]) ?>
            <?php if ($yesterday !== null): ?> · <?= t('home.yesterday', ['amount' => View::money($yesterday['total'])]) ?><?php endif; ?>
        </div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('wallet') ?> <?= t('home.payments_today') ?></div>
        <div class="value accent"><?= View::money($cash['payments']) ?></div>
        <div class="metric-sub"><?= t('home.payments_count', ['count' => (int) $cash['payments_cnt']]) ?></div>
    </div>
    <?php if (!$isCashier): ?>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('cash') ?> <?= t('home.cash_today') ?></div>
        <div class="value"><?= View::money($cash['net']) ?></div>
        <div class="metric-sub"><?= t('home.cash_split', ['cash' => View::money($cash['in_cash']), 'card' => View::money($cash['in_card'])]) ?><?php if ((float) $cash['out_total'] < 0): ?> · <?= t('home.cash_out', ['amount' => View::money(abs((float) $cash['out_total']))]) ?><?php endif; ?></div>
    </div>
    <?php endif; ?>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('calendar') ?> <?= t('home.due_today') ?></div>
        <div class="value<?= (float) $dueTotals['amount'] > 0 ? ' danger' : '' ?>"><?= View::money($dueTotals['amount']) ?></div>
        <div class="metric-sub<?= (int) $dueTotals['late_clients'] > 0 ? ' danger' : '' ?>"><?= t('home.due_clients', ['count' => (int) $dueTotals['clients'], 'late' => (int) $dueTotals['late_clients']]) ?></div>
    </div>
</div>

<div class="day-grid">
    <section class="card card-flush">
        <div class="card-head">
            <h2 class="h3"><?= t('home.due_title') ?></h2>
            <a href="/clients/debts?status=overdue"><?= t('home.all_debts') ?> →</a>
        </div>
        <?php if (!$dueList): ?>
            <?= View::emptyState('check', t('home.due_empty'), null, null, t('home.due_empty_hint')) ?>
        <?php else: ?>
            <div class="table-scroll">
            <table class="data dense stack-sm">
                <thead><tr><th><?= t('common.client') ?></th><th class="num"><?= t('home.to_pay') ?></th><th class="num"><?= t('debts.col_overdue') ?></th><th><span class="sr-only"><?= t('common.actions') ?></span></th></tr></thead>
                <tbody>
                <?php foreach ($dueList as $d): ?>
                    <?php $late = (int) $d['days'] > 0; $tel = preg_replace('/[^\d+]/', '', (string) $d['phone1']); ?>
                    <tr class="<?= $late ? 'row-danger' : 'row-warning' ?>">
                        <td>
                            <a href="/clients/<?= (int) $d['client_id'] ?>"><strong><?= View::e($d['full_name']) ?></strong></a>
                            <?php if ($tel !== ''): ?><a class="sub tel-link" href="tel:<?= View::e($tel) ?>"><?= View::e($d['phone1']) ?></a><?php endif; ?>
                        </td>
                        <td class="num"><?= View::money($d['due_amount']) ?><span class="sub"><?= $late ? t('home.payments_n', ['count' => (int) $d['due_count']]) : t('home.today_word') ?></span></td>
                        <td class="num"><?= $late ? '<span class="badge danger">' . t('debts.days', ['days' => (int) $d['days']]) . '</span>' : '<span class="muted">—</span>' ?></td>
                        <td class="row-actions">
                            <?php if (Auth::can('sales.create')): ?>
                            <a class="btn btn-accent btn-sm" href="/clients/<?= (int) $d['client_id'] ?>"
                               data-pay-plan="<?= (int) $d['plan_id'] ?>"
                               data-pay-client="<?= View::e($d['full_name']) ?>"
                               data-pay-remaining="<?= (float) $d['remaining'] ?>"
                               data-pay-due="<?= (float) $d['due_amount'] ?>"
                               data-pay-redirect="/dashboard"><?= t('debts.accept') ?></a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="day-side">
        <section class="card">
            <h2 class="h3"><?= t('home.quick_title') ?></h2>
            <div class="quick-actions">
                <?php if (Auth::can('sales.create')): ?><a class="qa-main" href="/sales/create"><?= Icon::svg('cart') ?> <?= t('nav.new_sale') ?></a><?php endif; ?>
                <?php if (Auth::can('clients.create')): ?><a href="/clients/create"><?= Icon::svg('user-plus') ?> <?= t('home.tile.add_client') ?></a><?php endif; ?>
                <?php if (Auth::can('products.receive')): ?><a href="/products"><?= Icon::svg('package-down') ?> <?= t('home.qa_receive') ?></a><?php endif; ?>
                <a href="/clients/debts"><?= Icon::svg('wallet') ?> <?= t('nav.debts') ?></a>
                <?php if ($canReports): ?>
                    <a href="/reports#cash-day"><?= Icon::svg('cash') ?> <?= t('home.qa_cash_day') ?></a>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-head"><h2 class="h3"><?= t('home.recent_sales') ?></h2><a href="/reports/sales"><?= t('home.all') ?> →</a></div>
            <?php if (!$recent): ?>
                <p class="muted"><?= t('home.no_sales') ?></p>
            <?php else: ?>
                <ul class="mini-list">
                    <?php foreach ($recent as $s): ?>
                        <li>
                            <a href="/sales/<?= (int) $s['id'] ?>/receipt"><?= View::e($s['receipt_number']) ?></a>
                            <span class="mini-name"><?= View::e($s['full_name'] ?? t('common.no_client')) ?></span>
                            <?php if ($s['sale_type'] !== 'cash'): ?><span class="badge plum"><?= t('sales.type_installment') ?></span><?php endif; ?>
                            <span class="r"><?= View::money($s['total_amount']) ?><span class="sub"><?= View::e(date('d.m H:i', strtotime($s['created_at']))) ?></span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head"><h2 class="h3"><?= t('home.low_stock') ?></h2><a href="/products?stock=low"><?= t('nav.products') ?> →</a></div>
            <?php if (!$lowStock): ?>
                <p class="muted"><?= t('home.low_stock_empty') ?></p>
            <?php else: ?>
                <ul class="mini-list">
                    <?php foreach ($lowStock as $p): ?>
                        <li>
                            <span class="mini-name"><?= View::e($p['model']) ?></span>
                            <span class="r"><span class="badge <?= (int) $p['qty_in_stock'] <= 0 ? 'danger' : 'warning' ?>"><?= (int) $p['qty_in_stock'] ?> <?= t('common.pcs_short') ?></span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../partials/pay_modal.php'; ?>
<script src="/assets/js/pay-modal.js"></script>
<?php if (!empty($_GET['paid_plan']) && ctype_digit((string) $_GET['paid_plan'])): ?>
<div hidden data-beacon="/debts/<?= (int) $_GET['paid_plan'] ?>/notify-payment"></div>
<?php endif; ?>
