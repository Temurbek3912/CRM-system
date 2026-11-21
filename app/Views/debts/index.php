<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $plans */
/** @var string $filter */
/** @var string $q */
/** @var array $totals */
/** @var array $ratings */

$tabs = [
    'active_overdue' => t('debts.filter_active'),
    'overdue'        => t('debts.filter_overdue'),
    'week'           => t('debts.filter_week'),
    'paid'           => t('debts.filter_paid'),
];
$selfUrl = '/clients/debts?status=' . rawurlencode($filter) . ($q !== '' ? '&q=' . rawurlencode($q) : '');
$open = in_array($filter, ['active_overdue', 'overdue', 'week'], true);
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.debts') ?></h1>
        <p class="topbar-sub"><?= t('debts.subtitle') ?></p>
    </div>
    <?php if (\App\Core\Auth::can('debts.mass_remind')): ?>
    <div class="topbar-actions">
        <a href="/debts/mass?group=<?= $filter === 'week' ? 'week' : 'overdue' ?>" class="btn btn-ghost"><?= Icon::svg('bell') ?> <?= t('remind.button') ?></a>
    </div>
    <?php endif; ?>
</div>
<?php if (\App\Core\Privacy::masked()) { require __DIR__ . '/../partials/privacy_veil.php'; return; } // скрыто (этап 7.3): списков с суммами нет в HTML ?>


<div class="metric-grid metric-grid-compact">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('wallet') ?> <?= t('debts.metric_remaining') ?></div>
        <div class="value"><?= View::money($totals['sum_remaining'] ?? 0) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('alert') ?> <?= t('debts.metric_overdue') ?></div>
        <div class="value<?= (float)($totals['sum_overdue'] ?? 0) > 0 ? ' danger' : '' ?>"><?= View::money($totals['sum_overdue'] ?? 0) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('calendar') ?> <?= t('debts.metric_week') ?></div>
        <div class="value accent"><?= View::money($totals['sum_week'] ?? 0) ?></div>
    </div>
</div>

<div class="toolbar">
    <nav class="segmented" aria-label="<?= t('debts.status') ?>">
        <?php foreach ($tabs as $key => $label): ?>
            <?php $cnt = (int)($totals['cnt_' . $key] ?? 0); ?>
            <a href="/clients/debts?status=<?= $key ?><?= $q !== '' ? '&amp;q=' . View::e(rawurlencode($q)) : '' ?>"<?= $filter === $key ? ' class="active" aria-current="page"' : '' ?>>
                <?= $label ?> <span class="count<?= $key === 'overdue' && $cnt > 0 ? ' danger' : '' ?>"><?= $cnt ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="/clients/debts" class="search-field" role="search">
        <input type="hidden" name="status" value="<?= View::e($filter) ?>">
        <?= Icon::svg('search') ?>
        <input type="search" name="q" value="<?= View::e($q) ?>" placeholder="<?= t('debts.search_placeholder') ?>" aria-label="<?= t('debts.search_placeholder') ?>">
    </form>
</div>

<div class="card card-flush">
    <?php if (!$plans): ?>
        <?= $q !== ''
            ? View::emptyState('search', t('debts.nothing_found'), '/clients/debts?status=' . rawurlencode($filter), null)
            : View::emptyState('wallet', $filter === 'paid' ? t('debts.empty_paid') : t('debts.empty_open'), null, null, $filter === 'paid' ? null : t('debts.empty_open_hint')) ?>
    <?php else: ?>
        <div class="table-scroll">
        <table class="data dense stack-sm" data-sortable>
            <thead>
                <tr>
                    <th data-sort="text"><?= t('common.client') ?></th>
                    <th data-sort="num" class="num"><?= t('debts.col_monthly') ?></th>
                    <th data-sort="date"><?= t('debts.next_payment') ?></th>
                    <th data-sort="num" class="num"<?= $open ? ' data-sort-default="desc"' : '' ?>><?= t('debts.col_overdue') ?></th>
                    <th data-sort="num" class="num"><?= t('overview.remaining') ?></th>
                    <th><span class="sr-only"><?= t('common.actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($plans as $p): ?>
                <?php
                $isOpen = in_array($p['status'], ['active', 'overdue'], true);
                $late = $isOpen && (int)$p['overdue_count'] > 0;
                $phone = trim((string)($p['phone1'] ?? ''));
                $tel = preg_replace('/[^\d+]/', '', $phone);
                $nextDue = $isOpen ? ($p['next_due_date'] ?? null) : null;
                $dueSoon = $nextDue && !$late && $nextDue <= date('Y-m-d', strtotime('+3 days'));
                ?>
                <tr class="<?= $late ? 'row-danger' : ($dueSoon ? 'row-warning' : '') ?>">
                    <td data-sort-value="<?= View::e($p['full_name']) ?>">
                        <a href="/clients/<?= (int)$p['client_id'] ?>"><strong><?= View::e($p['full_name']) ?></strong></a> <?= View::gradeBadge($ratings[(int) $p['client_id']] ?? null) ?>
                        <?php if ($phone !== ''): ?><a class="sub tel-link" href="tel:<?= View::e($tel) ?>"><?= View::e($phone) ?></a><?php endif; ?>
                    </td>
                    <td class="num" data-sort-value="<?= (float)$p['monthly_amount'] ?>">
                        <?= View::money($p['monthly_amount']) ?>
                        <span class="sub"><?= (int)$p['months'] ?> <?= t('common.months_short') ?></span>
                    </td>
                    <td data-sort-value="<?= View::e($nextDue ?? '9999-12-31') ?>">
                        <?php if ($nextDue): ?>
                            <span<?= $nextDue < date('Y-m-d') ? ' class="text-danger"' : '' ?>><?= View::e(date('d.m.Y', strtotime($nextDue))) ?></span>
                            <span class="sub"><?= View::money($p['next_due_amount']) ?></span>
                        <?php elseif ($p['status'] === 'paid'): ?>
                            <span class="badge success"><?= t('status.paid') ?></span>
                        <?php elseif ($p['status'] === 'cancelled'): ?>
                            <span class="badge neutral"><?= t('status.cancelled') ?></span>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td class="num" data-sort-value="<?= $late ? (int)$p['days_overdue'] : 0 ?>">
                        <?php if ($late): ?>
                            <span class="badge danger"><?= t('debts.days', ['days' => (int)$p['days_overdue']]) ?></span>
                            <span class="sub danger"><?= t('debts.overdue_payments', ['count' => (int)$p['overdue_count'], 'amount' => View::money($p['overdue_amount'])]) ?></span>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="num" data-sort-value="<?= (float)$p['remaining'] ?>">
                        <strong class="money-strong"><?= View::money($p['remaining']) ?></strong>
                        <span class="sub"><?= t('debts.of_total', ['amount' => View::money($p['total_amount'])]) ?></span>
                    </td>
                    <td class="row-actions">
                        <?php if ($isOpen && (float)$p['remaining'] > 0 && \App\Core\Auth::can('sales.create')): ?>
                            <a class="btn btn-accent btn-sm" href="/clients/<?= (int)$p['client_id'] ?>"
                               data-pay-plan="<?= (int)$p['id'] ?>"
                               data-pay-client="<?= View::e($p['full_name']) ?>"
                               data-pay-remaining="<?= (float)$p['remaining'] ?>"
                               data-pay-due="<?= (float)($late ? $p['overdue_amount'] : ($p['next_due_amount'] ?? 0)) ?>"
                               data-pay-redirect="<?= View::e($selfUrl) ?>"><?= t('debts.accept') ?></a>
                        <?php endif; ?>
                        <details class="action-menu">
                            <summary aria-label="<?= t('common.actions') ?>: <?= View::e($p['full_name']) ?>"><?= Icon::svg('more') ?></summary>
                            <div class="menu">
                                <a href="/clients/<?= (int)$p['client_id'] ?>"><?= Icon::svg('users') ?> <?= t('debts.open_client') ?></a>
                                <?php if ($tel !== ''): ?>
                                    <a href="tel:<?= View::e($tel) ?>"><?= Icon::svg('phone') ?> <?= t('debts.call') ?></a>
                                <?php endif; ?>
                                <?php if ($isOpen && !empty($p['telegram_chat_id'])): ?>
                                    <form method="post" action="/clients/<?= (int)$p['client_id'] ?>/remind">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="redirect" value="<?= View::e($selfUrl) ?>">
                                        <button type="submit"><?= Icon::svg('bell') ?> <?= t('clients.remind_debt') ?></button>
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
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/pay_modal.php'; ?>

<?php if (!empty($_GET['paid_plan']) && ctype_digit((string) $_GET['paid_plan'])): ?>
<div hidden data-beacon="/debts/<?= (int) $_GET['paid_plan'] ?>/notify-payment"></div>
<?php endif; ?>
<script src="/assets/js/pay-modal.js"></script>
