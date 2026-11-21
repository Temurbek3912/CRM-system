<?php
use App\Core\Icon;
use App\Core\View;
/** @var string $from */
/** @var string $to */
/** @var array $summary */
/** @var string $prevFrom */
/** @var string $prevTo */
/** @var array $prevSummary */
/** @var array $paymentSplit */
/** @var array $topProducts */
/** @var array $topClients */
/** @var string $day */
/** @var array $dayCash */
/** @var array $dayMoves */
/** @var array $cashChart */
?>
<div class="topbar">
    <div>
        <h1><?= t('reports.title') ?></h1>
        <p class="topbar-sub"><?= t('reports.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/reports/income" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('reports.back_to_short') ?></a>
    </div>
</div>
<?php if (\App\Core\Privacy::masked()) { require __DIR__ . '/../partials/privacy_veil.php'; return; } // скрыто (этап 7.3): списков с суммами нет в HTML ?>


<?php
$kindLabels = [
    'sale'         => t('cashday.kind_sale'),
    'down_payment' => t('cashday.kind_down_payment'),
    'payment'      => t('cashday.kind_payment'),
    'refund'       => t('cashday.kind_refund'),
    'cash_in'      => t('cashday.kind_cash_in'),
    'cash_out'     => t('cashday.kind_cash_out'),
    'adjustment'   => t('cashday.kind_adjustment'),
];
$dayTotal = $dayCash['cash']['net'] + $dayCash['card']['net'];
?>
<section class="card" id="cash-day">
    <div class="card-head cash-day-head">
        <h2 class="h3"><?= Icon::svg('cash') ?> <?= t('cashday.title') ?></h2>
        <form method="get" action="/reports#cash-day" class="cash-day-form">
            <input type="hidden" name="from" value="<?= View::e($from) ?>">
            <input type="hidden" name="to" value="<?= View::e($to) ?>">
            <label for="cashDay" class="sr-only"><?= t('cashday.date') ?></label>
            <input type="date" id="cashDay" name="day" value="<?= View::e($day) ?>" max="<?= date('Y-m-d') ?>" data-autosubmit>
            <button type="button" class="btn btn-ghost btn-sm no-print" data-print><?= Icon::svg('printer') ?> <?= t('common.print') ?></button>
        </form>
    </div>
    <div class="metric-grid metric-grid-compact cash-day-metrics">
        <div class="metric-card"><div class="label"><?= t('common.cash') ?></div><div class="value"><?= View::money($dayCash['cash']['net']) ?></div>
            <div class="metric-sub"><?= t('reports.cash_in') ?> <?= View::money($dayCash['cash']['in']) ?><?php if ($dayCash['cash']['out'] > 0): ?> · <?= t('reports.cash_out') ?> <?= View::money($dayCash['cash']['out']) ?><?php endif; ?></div></div>
        <div class="metric-card"><div class="label"><?= t('common.card') ?></div><div class="value"><?= View::money($dayCash['card']['net']) ?></div>
            <div class="metric-sub"><?= t('reports.cash_in') ?> <?= View::money($dayCash['card']['in']) ?><?php if ($dayCash['card']['out'] > 0): ?> · <?= t('reports.cash_out') ?> <?= View::money($dayCash['card']['out']) ?><?php endif; ?></div></div>
        <div class="metric-card"><div class="label"><?= t('cashday.total') ?></div><div class="value accent"><?= View::money($dayTotal) ?></div>
            <div class="metric-sub"><?= t('cashday.moves_count', ['count' => count($dayMoves)]) ?></div></div>
    </div>

    <div class="table-scroll">
    <table class="data dense stack-sm cash-kinds">
        <thead><tr><th><?= t('cashday.operation') ?></th><th class="num"><?= t('common.cash') ?></th><th class="num"><?= t('common.card') ?></th><th class="num"><?= t('cashday.total') ?></th></tr></thead>
        <tbody>
        <?php foreach ($kindLabels as $kind => $label): ?>
            <?php $row = $dayCash['by_kind'][$kind] ?? ['cash' => 0, 'card' => 0]; ?>
            <tr class="<?= ((float)$row['cash'] == 0.0 && (float)$row['card'] == 0.0) ? 'row-muted' : '' ?>">
                <td><?= $label ?></td>
                <td class="num"><?= View::money($row['cash']) ?></td>
                <td class="num"><?= View::money($row['card']) ?></td>
                <td class="num"><strong><?= View::money((float)$row['cash'] + (float)$row['card']) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        <tr class="row-total">
            <td><?= t('cashday.in_till') ?></td>
            <td class="num"><?= View::money($dayCash['cash']['net']) ?></td>
            <td class="num"><?= View::money($dayCash['card']['net']) ?></td>
            <td class="num"><strong><?= View::money($dayTotal) ?></strong></td>
        </tr>
        </tbody>
    </table>
    </div>

    <details class="cash-moves"<?= $dayMoves && count($dayMoves) <= 15 ? ' open' : '' ?>>
        <summary><?= t('cashday.moves') ?> (<?= count($dayMoves) ?>)</summary>
        <?php if (!$dayMoves): ?>
            <p class="muted"><?= t('cashday.no_moves') ?></p>
        <?php else: ?>
            <div class="table-scroll">
            <table class="data dense stack-sm">
                <thead><tr><th><?= t('cashday.time') ?></th><th><?= t('cashday.operation') ?></th><th><?= t('cashday.method') ?></th><th class="num"><?= t('common.amount') ?></th><th><?= t('cashday.receipt_client') ?></th><th><?= t('cashday.staff') ?></th></tr></thead>
                <tbody>
                <?php foreach ($dayMoves as $m): ?>
                    <tr>
                        <td><?= View::e(date('H:i', strtotime($m['occurred_at']))) ?></td>
                        <td><?= $kindLabels[$m['kind']] ?? View::e($m['kind']) ?></td>
                        <td><?= $m['method'] === 'card' ? t('common.card') : t('common.cash') ?></td>
                        <td class="num"><strong class="<?= (float)$m['amount'] < 0 ? 'text-danger' : '' ?>"><?= View::money($m['amount']) ?></strong></td>
                        <td>
                            <?php if (!empty($m['receipt_number'])): ?><a href="/sales/<?= (int)$m['sale_id'] ?>/receipt"><?= View::e($m['receipt_number']) ?></a><?php endif; ?>
                            <?php if (!empty($m['client_name'])): ?><span class="sub"><a href="/clients/<?= (int)$m['client_id'] ?>"><?= View::e($m['client_name']) ?></a></span><?php endif; ?>
                            <?php if (empty($m['receipt_number']) && empty($m['client_name'])): ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td><?= View::e($m['user_name'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </details>
</section>

<div class="card">
    <div class="pill-toggle" id="rangePresets" style="margin-bottom:14px;">
        <a href="#" data-days="0"><?= t('overview.period_today') ?></a>
        <a href="#" data-days="7"><?= t('reports.days_7') ?></a>
        <a href="#" data-days="30"><?= t('reports.days_30') ?></a>
        <a href="#" data-days="365"><?= t('overview.period_year') ?></a>
    </div>
    <form method="get" action="/reports" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
        <div class="field" style="margin-bottom:0;">
            <label for="from"><?= t('reports.from_date') ?></label>
            <input type="date" id="from" name="from" value="<?= View::e($from) ?>">
        </div>
        <div class="field" style="margin-bottom:0;">
            <label for="to"><?= t('reports.to_date') ?></label>
            <input type="date" id="to" name="to" value="<?= View::e($to) ?>">
        </div>
        <button type="submit" class="btn btn-primary"><?= t('reports.show') ?></button>
        <a href="/reports/export.csv?from=<?= View::e($from) ?>&amp;to=<?= View::e($to) ?>" class="btn btn-ghost">
            <?= Icon::svg('printer') ?> <?= t('reports.download_csv') ?>
        </a>
    </form>
</div>
<section class="card">
    <div class="card-head"><h2 class="h3"><?= t('cashday.chart_title') ?></h2></div>
    <div class="chart-legend">
        <span><i style="background:#6d2c5e"></i><?= t('common.cash') ?></span>
        <span><i style="background:#c17a3a"></i><?= t('common.card') ?></span>
    </div>
    <div class="chart-box">
        <canvas id="cashChart" role="img" aria-label="<?= t('cashday.chart_title') ?>"></canvas>
    </div>
    <p class="field-hint"><?= t('cashday.chart_hint') ?></p>
</section>
<script src="/assets/js/chart-render.js"></script>
<?= View::data('reports-data', [
    'chart'       => ['labels' => $cashChart['labels'], 'profit' => $cashChart['cash'], 'debt' => $cashChart['card']],
    'seriesNames' => [t('common.cash'), t('common.card')],
    'currency'    => t('common.currency'),
]) ?>
<script src="/assets/js/pages/reports.js"></script>

<div class="metric-grid">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('cart', '', 1.6) ?> <?= t('reports.revenue_period') ?></div>
        <div class="value accent"><?= View::money($summary['revenue']) ?></div>
        <?= View::delta($summary['revenue'], $prevSummary['revenue']) ?? '' ?>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('chart', '', 1.6) ?> <?= t('reports.profit_period') ?></div>
        <div class="value success"><?= View::money($summary['profit']) ?></div>
        <?= View::delta($summary['profit'], $prevSummary['profit']) ?? '' ?>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('wallet', '', 1.6) ?> <?= t('reports.debt_collected') ?></div>
        <div class="value"><?= View::money($summary['debt_collected']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('wallet', '', 1.6) ?> <?= t('reports.debt_issued') ?></div>
        <div class="value"><?= View::money($summary['debt_issued']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('receipt', '', 1.6) ?> <?= t('reports.sales_count') ?></div>
        <div class="value"><?= (int)$summary['sales_count'] ?></div>
        <?= View::delta($summary['sales_count'], $prevSummary['sales_count']) ?? '' ?>
    </div>
    <?php if ($summary['returned'] > 0): ?>
        <div class="metric-card">
            <div class="label"><?= Icon::svg('undo', '', 1.6) ?> <?= t('reports.returned_amount') ?></div>
            <div class="value danger"><?= View::money($summary['returned']) ?></div>
            <?php if ($summary['refunds_paid'] > 0): ?>
                <div style="font-size:12.5px; color:var(--ink-secondary); margin-top:4px;"><?= t('reports.refunds_paid') ?>: <?= View::money($summary['refunds_paid']) ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="section-title"><?= t('reports.compare_title') ?></div>
    <p style="font-size:13px; color:var(--ink-secondary); margin-top:-8px;">
        <?= t('reports.compare_hint') ?>
    </p>
    <div class="table-scroll">
    <table class="data">
        <thead><tr><th></th><th><?= t('reports.current_period') ?><br><span style="font-weight:400; color:var(--ink-secondary);"><?= View::e($from) ?> — <?= View::e($to) ?></span></th><th><?= t('reports.previous_period') ?><br><span style="font-weight:400; color:var(--ink-secondary);"><?= View::e($prevFrom) ?> — <?= View::e($prevTo) ?></span></th></tr></thead>
        <tbody>
            <tr><td><?= t('reports.revenue') ?></td><td><?= View::money($summary['revenue']) ?></td><td><?= View::money($prevSummary['revenue']) ?></td></tr>
            <tr><td><?= t('reports.profit') ?></td><td><?= View::money($summary['profit']) ?></td><td><?= View::money($prevSummary['profit']) ?></td></tr>
            <tr><td><?= t('reports.sales_count') ?></td><td><?= (int)$summary['sales_count'] ?></td><td><?= (int)$prevSummary['sales_count'] ?></td></tr>
        </tbody>
    </table>
    </div>
</div>

<div class="card">
    <div class="section-title"><?= t('reports.money_received_title') ?></div>
    <p style="font-size:13px; color:var(--ink-secondary); margin-top:-8px;">
        <?= t('reports.money_received_hint') ?>
    </p>
    <div class="metric-grid" style="margin-bottom:0;">
        <?php foreach (['cash' => 'wallet', 'card' => 'card'] as $method => $icon): ?>
            <div class="metric-card">
                <div class="label"><?= Icon::svg($icon, '', 1.6) ?> <?= t('common.' . $method) ?></div>
                <div class="value"><?= View::money($paymentSplit[$method]['net']) ?></div>
                <div style="font-size:12.5px; color:var(--ink-secondary); margin-top:4px;">
                    <?= t('reports.cash_in') ?>: <?= View::money($paymentSplit[$method]['in']) ?>
                    <?php if ($paymentSplit[$method]['out'] > 0): ?>
                        · <?= t('reports.cash_out') ?>: <?= View::money($paymentSplit[$method]['out']) ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem;">
    <div class="card">
        <div class="section-title"><?= t('reports.top_products') ?></div>
        <?php if (!$topProducts): ?>
            <p style="color:var(--ink-secondary); font-size:14px;"><?= t('reports.no_data') ?></p>
        <?php else: ?>
            <div class="table-scroll">
            <table class="data">
                <thead><tr><th><?= t('common.product') ?></th><th><?= t('reports.sold_qty') ?></th><th><?= t('common.amount') ?></th></tr></thead>
                <tbody>
                <?php foreach ($topProducts as $p): ?>
                    <tr>
                        <td><?= View::e($p['model']) ?></td>
                        <td><?= (int)$p['qty'] ?></td>
                        <td><?= View::money($p['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="section-title"><?= t('reports.top_clients') ?></div>
        <?php if (!$topClients): ?>
            <p style="color:var(--ink-secondary); font-size:14px;"><?= t('reports.no_data') ?></p>
        <?php else: ?>
            <div class="table-scroll">
            <table class="data">
                <thead><tr><th><?= t('common.client') ?></th><th><?= t('reports.purchase_total') ?></th></tr></thead>
                <tbody>
                <?php foreach ($topClients as $c): ?>
                    <tr>
                        <td><?= $c['id'] ? '<a href="/clients/' . (int)$c['id'] . '">' . View::e($c['full_name']) . '</a>' : View::e($c['full_name']) ?></td>
                        <td><?= View::money($c['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>
</div>
