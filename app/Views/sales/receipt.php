<?php
use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Icon;
use App\Core\View;
/** @var array $sale */
/** @var array $items */
/** @var array|null $plan */
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= t('sales.receipt') ?> <?= View::e($sale['receipt_number']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
        body { display:flex; justify-content:center; padding:24px; background:var(--paper); }
        .receipt { background:#fff; width:320px; padding:22px 24px; font-size:13px; border-radius:var(--radius-md); box-shadow:var(--shadow-md); }
        .receipt h2 { font-size:16px; text-align:center; margin-bottom:2px; }
        .receipt .sub { text-align:center; color:var(--ink-secondary); font-size:12px; margin-bottom:14px; }
        .receipt table { width:100%; border-collapse:collapse; margin-bottom:10px; }
        .receipt td { padding:4px 0; font-size:12.5px; vertical-align:top; }
        .receipt .total-row td { border-top:1px dashed #999; padding-top:8px; font-weight:700; font-size:14px; }
        .toolbar { text-align:center; margin-top:16px; display:flex; gap:8px; justify-content:center; flex-wrap:wrap; }
        @media print { body { padding:0; background:#fff; } .receipt { box-shadow:none; border-radius:0; } }
    </style>
</head>
<body>
<div>
    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success no-print" role="status" style="max-width:320px;"><?= Icon::svg('check') ?> <?= View::e($_SESSION['flash_success']) ?></div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>
    <div class="receipt">
        <img src="/assets/img/logo.gif" alt="" style="display:block; max-width:140px; margin:0 auto 10px;">
        <h2><?= t('sales.receipt') ?> <?= View::e($sale['receipt_number']) ?></h2>
        <div class="sub"><?= View::e($sale['created_at']) ?></div>

        <?php if ($sale['client_name']): ?>
            <p><?= t('common.client') ?>: <strong><?= View::e($sale['client_name']) ?></strong><br><?= View::e($sale['client_phone']) ?></p>
        <?php endif; ?>

        <table>
            <?php $cashSum = 0; $creditSum = 0; ?>
            <?php foreach ($items as $it): ?>
                <?php
                $isCredit = $it['payment_method'] === 'installment';
                if ($isCredit) { $creditSum += $it['line_total']; } else { $cashSum += $it['line_total']; }
                ?>
                <tr>
                    <td colspan="2">
                        <?= View::e($it['model']) ?>
                        <?php if ($sale['sale_type'] === 'mixed'): ?>
                            <span style="font-size:11px; color:var(--ink-secondary);">(<?= $isCredit ? t('sales.on_credit') : t('sales.cash_word') ?>)</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td style="color:var(--ink-secondary);"><?= (int)$it['quantity'] ?> × <?= number_format($it['unit_price'],0,'.',' ') ?></td>
                    <td style="text-align:right;"><?= number_format($it['line_total'],0,'.',' ') ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td><?= t('sales.grand_total') ?></td>
                <td style="text-align:right;"><?= View::money($sale['total_amount']) ?></td>
            </tr>
        </table>

        <?php if ($sale['sale_type'] === 'mixed'): ?>
            <div style="border-top:1px dashed #999; padding-top:8px; margin-bottom:6px; font-size:12.5px;">
                <div style="display:flex; justify-content:space-between;"><span><?= t('sales.paid_now') ?></span><span><?= View::money($cashSum) ?></span></div>
                <div style="display:flex; justify-content:space-between;"><span><?= t('sales.to_installment') ?></span><span><?= View::money($creditSum) ?></span></div>
            </div>
        <?php endif; ?>

        <?php if ($cashSum > 0 || ($plan && (float)$plan['down_payment'] > 0)): ?>
            <p class="sub" style="margin:4px 0 0;">
                <?= t('sales.payment_method_label') ?>: <?= $sale['cash_payment_method'] === 'card' ? t('sales.by_card') : t('sales.by_cash') ?>
            </p>
        <?php endif; ?>

        <?php if ($plan): ?>
            <div style="border-top:1px dashed #999; padding-top:10px; margin-top:6px;">
                <p style="margin:0 0 4px;"><strong><?= t('sales.installment_for', ['months' => (int)$plan['months']]) ?></strong></p>
                <p style="margin:0;"><?= t('sales.down_payment') ?>: <?= View::money($plan['down_payment']) ?></p>
                <p style="margin:0;"><?= t('sales.monthly') ?>: <?= View::money($plan['monthly_amount']) ?></p>
                <?php if (!empty($schedule)): ?>
                    <p style="margin:8px 0 2px;"><strong><?= t('schedule.title') ?></strong></p>
                    <table style="width:100%; font-size:12.5px;">
                        <?php foreach ($schedule as $row): ?>
                            <tr>
                                <td><?= (int)$row['seq'] ?>.</td>
                                <td><?= View::e(date('d.m.Y', strtotime($row['due_date']))) ?></td>
                                <td style="text-align:right;"><?= number_format((float)$row['amount_due'], 0, '.', ' ') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <p class="sub" style="margin-top:14px;"><?= t('sales.thank_you') ?></p>
    </div>

    <div class="toolbar no-print">
        <button class="btn btn-primary" onclick="window.print()"><?= Icon::svg('printer') ?> <?= t('common.print') ?></button>
        <?php if (\App\Core\Auth::role() !== 'cashier'): ?>
            <a href="/sales/<?= (int)$sale['id'] ?>/return" class="btn btn-ghost"><?= Icon::svg('undo') ?> <?= t('sales.make_return') ?></a>
        <?php endif; ?>
        <a href="/sales" class="btn btn-ghost"><?= t('sales.back_to_list') ?></a>
    </div>
</div>

<?php if ($plan): ?>
<script>
    // Тихо, в фоне — чек уже открыт и его можно печатать, ждать ответ от
    // Telegram не нужно (интернета может не быть вовсе — тогда просто ничего
    // не произойдёт, без ошибки на экране).
    fetch('/sales/<?= (int)$sale['id'] ?>/notify', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: '<?= Csrf::token() ?>' }) }).catch(function () {});
</script>
<?php endif; ?>
</body>
</html>
