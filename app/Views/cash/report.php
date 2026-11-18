<?php
use App\Core\Icon;
use App\Core\View;
/** @var array $report */

$sh = $report['shift'];
$t = $report['totals'];
$closed = $sh['closed_at'] !== null;
$kindLabels = [
    'sale'         => t('cashday.kind_sale'),
    'down_payment' => t('cashday.kind_down_payment'),
    'payment'      => t('cashday.kind_payment'),
    'refund'       => t('cashday.kind_refund'),
    'cash_in'      => t('cashday.kind_cash_in'),
    'cash_out'     => t('cashday.kind_cash_out'),
    'adjustment'   => t('cashday.kind_adjustment'),
];
$reasonLabels = [
    'change' => t('shift.reason_change'), 'other_in' => t('shift.reason_other_in'),
    'expense' => t('shift.reason_expense'), 'collection' => t('shift.reason_collection'), 'other_out' => t('shift.reason_other_out'),
];
$diff = $closed ? (float) $sh['difference'] : null;
?>
<div class="topbar no-print">
    <div>
        <h1><?= $closed ? t('shift.z_title', ['n' => (int) $sh['id']]) : t('shift.x_title', ['n' => (int) $sh['id']]) ?></h1>
        <p class="topbar-sub"><?= $closed ? t('shift.z_sub') : t('shift.x_sub') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/cash" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('shift.title') ?></a>
        <button type="button" class="btn btn-primary" data-print><?= Icon::svg('printer') ?> <?= t('common.print') ?></button>
    </div>
</div>

<section class="card z-report">
    <h2 class="h3 print-only"><?= $closed ? t('shift.z_title', ['n' => (int) $sh['id']]) : t('shift.x_title', ['n' => (int) $sh['id']]) ?></h2>
    <dl class="z-meta">
        <dt><?= t('shift.opened_at') ?></dt><dd><?= View::e(date('d.m.Y H:i', strtotime($sh['opened_at']))) ?> · <?= View::e($sh['opened_by_name'] ?? '—') ?></dd>
        <?php if ($closed): ?>
        <dt><?= t('shift.closed_at') ?></dt><dd><?= View::e(date('d.m.Y H:i', strtotime($sh['closed_at']))) ?> · <?= View::e($sh['closed_by_name'] ?? '—') ?></dd>
        <?php endif; ?>
        <?php if (trim((string) $sh['note']) !== ''): ?>
        <dt><?= t('shift.note') ?></dt><dd><?= View::e($sh['note']) ?></dd>
        <?php endif; ?>
    </dl>

    <div class="table-scroll">
    <table class="data dense z-table">
        <thead><tr><th><?= t('cashday.operation') ?></th><th class="num"><?= t('common.cash') ?></th><th class="num"><?= t('common.card') ?></th></tr></thead>
        <tbody>
        <?php foreach ($kindLabels as $kind => $label): ?>
            <?php $row = $t['by_kind'][$kind] ?? ['cash' => 0, 'card' => 0]; if ($kind === 'adjustment' && !$row['cash'] && !$row['card']) continue; ?>
            <tr class="<?= ((float) $row['cash'] == 0.0 && (float) $row['card'] == 0.0) ? 'row-muted' : '' ?>">
                <td><?= $label ?></td>
                <td class="num"><?= View::money($row['cash']) ?></td>
                <td class="num"><?= View::money($row['card']) ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="row-total"><td><?= t('shift.net_shift') ?></td><td class="num"><?= View::money($t['cash']['net']) ?></td><td class="num"><?= View::money($t['card']['net']) ?></td></tr>
        </tbody>
    </table>
    </div>

    <table class="data dense z-table z-balance">
        <tbody>
        <tr><td><?= t('shift.opening_cash') ?></td><td class="num"><?= View::money($sh['opening_cash']) ?></td></tr>
        <tr><td><?= t('shift.expected') ?></td><td class="num"><strong><?= View::money($report['expected']) ?></strong></td></tr>
        <?php if ($closed): ?>
        <tr><td><?= t('shift.counted') ?></td><td class="num"><strong><?= View::money($sh['counted_cash']) ?></strong></td></tr>
        <tr class="<?= abs($diff) >= 0.005 ? 'row-danger' : '' ?>">
            <td><?= $diff < -0.004 ? t('shift.shortage') : ($diff > 0.004 ? t('shift.surplus') : t('shift.difference')) ?></td>
            <td class="num"><strong><?= ($diff > 0.004 ? '+' : '') . View::money($diff) ?></strong></td>
        </tr>
        <?php endif; ?>
        <tr><td><?= t('shift.card_total') ?></td><td class="num"><?= View::money($t['card']['net']) ?></td></tr>
        </tbody>
    </table>

    <details class="cash-moves"<?= count($report['moves']) <= 15 ? ' open' : '' ?>>
        <summary><?= t('cashday.moves') ?> (<?= count($report['moves']) ?>)</summary>
        <?php if (!$report['moves']): ?>
            <p class="muted"><?= t('cashday.no_moves') ?></p>
        <?php else: ?>
        <div class="table-scroll">
        <table class="data dense stack-sm">
            <thead><tr><th><?= t('cashday.time') ?></th><th><?= t('cashday.operation') ?></th><th><?= t('cashday.method') ?></th><th class="num"><?= t('common.amount') ?></th><th><?= t('cashday.receipt_client') ?></th><th><?= t('cashday.staff') ?></th></tr></thead>
            <tbody>
            <?php foreach ($report['moves'] as $m): ?>
                <tr>
                    <td data-label="<?= t('cashday.time') ?>"><?= View::e(date('H:i', strtotime($m['occurred_at']))) ?></td>
                    <td data-label="<?= t('cashday.operation') ?>"><?= $kindLabels[$m['kind']] ?? View::e($m['kind']) ?><?= $m['reason'] ? ' · ' . ($reasonLabels[$m['reason']] ?? View::e($m['reason'])) : '' ?><?= ($m['note'] !== '' && $m['note'] !== 'overpayment') ? '<br><span class="muted">' . View::e($m['note']) . '</span>' : '' ?></td>
                    <td data-label="<?= t('cashday.method') ?>"><?= $m['method'] === 'card' ? t('common.card') : t('common.cash') ?></td>
                    <td class="num" data-label="<?= t('common.amount') ?>"><?= View::money($m['amount']) ?></td>
                    <td data-label="<?= t('cashday.receipt_client') ?>"><?= View::e($m['receipt_number'] ?? '') ?><?= $m['client_name'] ? ' · ' . View::e($m['client_name']) : '' ?></td>
                    <td data-label="<?= t('cashday.staff') ?>"><?= View::e($m['user_name'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </details>
</section>
