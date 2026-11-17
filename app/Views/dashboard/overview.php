<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/**
 * @var array $kpi
 * @var array $chart
 * @var array $topDebtors
 * @var array $lowStock
 * @var array|null $backupBanner
 * @var bool $telegramReady
 */
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.income') ?></h1>
        <p class="topbar-sub"><?= t('overview.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/reports" class="btn btn-ghost"><?= Icon::svg('chart') ?> <?= t('overview.full_report') ?></a>
    </div>
</div>

<?php if ($backupBanner && Auth::role() === 'owner'): ?>
    <div class="alert alert-<?= $backupBanner['tone'] === 'danger' ? 'danger' : 'warning' ?>" style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
        <span><?= View::e($backupBanner['text']) ?></span>
        <a href="/settings" class="btn btn-ghost" style="white-space:nowrap;"><?= t('overview.configure') ?></a>
    </div>
<?php endif; ?>

<div class="metric-grid">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('cart', '', 1.6) ?> <?= t('overview.revenue_today') ?></div>
        <div class="value accent"><?= View::money($kpi['revenue_today']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('chart', '', 1.6) ?> <?= t('overview.profit_today') ?></div>
        <div class="value success"><?= View::money($kpi['profit_today']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('wallet', '', 1.6) ?> <?= t('overview.total_debt') ?></div>
        <div class="value"><?= View::money($kpi['total_debt']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('alert', '', 1.6) ?> <?= t('overview.overdue') ?></div>
        <div class="value danger"><?= View::money($kpi['overdue_debt']) ?></div>
    </div>
</div>

<div class="card">
    <div class="topbar" style="margin-bottom:12px;">
        <h3 style="margin:0;"><?= t('overview.chart_title') ?></h3>
        <div id="periodBtns" class="no-print">
            <button type="button" class="btn btn-ghost" data-period="week"><?= t('overview.period_week') ?></button>
            <button type="button" class="btn btn-ghost" data-period="month"><?= t('overview.period_month') ?></button>
            <button type="button" class="btn btn-ghost" data-period="season"><?= t('overview.period_season') ?></button>
            <button type="button" class="btn btn-ghost" data-period="year"><?= t('overview.period_year') ?></button>
        </div>
    </div>
    <div style="display:flex; gap:16px; font-size:13px; color:var(--ink-secondary); margin-bottom:8px;">
        <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#6d2c5e;margin-right:4px;"></span><?= t('overview.legend_profit') ?></span>
        <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#c17a3a;margin-right:4px;"></span><?= t('overview.legend_debt') ?></span>
    </div>
    <div style="position:relative; height:280px;">
        <canvas id="cmpChart" role="img" aria-label="<?= t('overview.chart_title') ?>"></canvas>
    </div>
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem;">
    <div class="card">
        <h3><?= t('overview.top_debtors') ?></h3>
        <?php if (!$topDebtors): ?>
            <p style="color:var(--ink-secondary); font-size:14px;"><?= t('overview.no_overdue') ?></p>
        <?php else: ?>
            <table class="data">
                <thead><tr><th><?= t('common.client') ?></th><th><?= t('overview.days_overdue') ?></th><th><?= t('overview.remaining') ?></th></tr></thead>
                <tbody>
                <?php foreach ($topDebtors as $d): ?>
                    <tr>
                        <td><a href="/clients/<?= (int)$d['id'] ?>"><?= View::e($d['full_name']) ?></a></td>
                        <td><span class="badge danger"><?= (int)$d['days_overdue'] ?> <?= t('common.days_short') ?></span></td>
                        <td><?= View::money($d['remaining']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3><?= t('overview.low_stock') ?></h3>
        <?php if (!$lowStock): ?>
            <p style="color:var(--ink-secondary); font-size:14px;"><?= t('overview.stock_ok') ?></p>
        <?php else: ?>
            <table class="data">
                <thead><tr><th><?= t('common.product') ?></th><th><?= t('overview.remaining_qty') ?></th></tr></thead>
                <tbody>
                <?php foreach ($lowStock as $p): ?>
                    <tr>
                        <td><a href="/products/<?= (int)$p['id'] ?>"><?= View::e($p['model']) ?></a></td>
                        <td><span class="badge warning"><?= (int)$p['qty_in_stock'] ?> <?= t('common.pcs_short') ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script src="/assets/js/chart-render.js"></script>
<script>
(function () {
    var initialChart = <?= json_encode($chart, JSON_UNESCAPED_UNICODE) ?>;
    var fmt = function (v, short) {
        var n = Number(v);
        if (short && Math.abs(n) >= 1000) { return Math.round(n / 1000) + 'k'; }
        return n.toLocaleString('ru-RU') + ' <?= addslashes(t('common.currency')) ?>';
    };

    var chart = renderComparisonChart('cmpChart', initialChart, {
        colors: ['#6d2c5e', '#c17a3a'],
        seriesNames: [<?= json_encode(t('overview.legend_profit')) ?>, <?= json_encode(t('overview.legend_debt')) ?>],
        formatValue: fmt
    });

    document.getElementById('periodBtns').addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-period]');
        if (!btn || !chart) return;
        fetch('/dashboard/chart-data?period=' + btn.dataset.period)
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (data) { chart.update(data); })
            .catch(function () { /* график остаётся прежним — это не критично */ });
    });
})();

<?php if ($telegramReady): ?>
// Тихая фоновая проверка: новые подключения клиентов + напоминания о просрочке.
// Запускается ПОСЛЕ того, как страница уже отрисована — если интернета сейчас
// нет, пользователь этого даже не заметит, дашборд уже полностью загружен.
fetch('/dashboard/telegram-check', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: '<?= Csrf::token() ?>' }) }).catch(function () {});
<?php endif; ?>
</script>
