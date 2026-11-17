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
?>
<div class="topbar">
    <div>
        <h1><?= t('reports.title') ?></h1>
        <p class="topbar-sub"><?= t('reports.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/dashboard/overview" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('reports.back_to_short') ?></a>
    </div>
</div>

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
<script>
document.getElementById('rangePresets').addEventListener('click', function (e) {
    var a = e.target.closest('a');
    if (!a) return;
    e.preventDefault();
    var days = Number(a.dataset.days);
    var to = new Date();
    var from = new Date();
    from.setDate(from.getDate() - days);
    var fmt = function (d) { return d.toISOString().slice(0, 10); };
    document.getElementById('from').value = fmt(from);
    document.getElementById('to').value = fmt(to);
    document.querySelector('form[action="/reports"]').submit();
});
</script>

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
