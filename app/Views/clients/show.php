<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $client */
/** @var array $sales */
/** @var array $plans */
/** @var array $paymentsByPlan */
/** @var bool $telegramReady */
/** @var string|null $telegramLink */

$statusLabels = [
    'active' => [t('status.active'), 'success'],
    'overdue' => [t('status.overdue'), 'danger'],
    'paid' => [t('status.paid'), 'success'],
    'cancelled' => [t('status.cancelled'), 'warning'],
];
?>
<div class="topbar">
    <h1><?= View::e($client['full_name']) ?> <span style="font-size:15px; font-weight:400; color:var(--ink-secondary);">#<?= (int)$client['id'] ?></span></h1>
    <div class="topbar-actions">
        <a href="/clients/<?= (int)$client['id'] ?>/edit" class="btn btn-ghost"><?= Icon::svg('edit') ?> <?= t('common.edit') ?></a>
        <?php if (in_array(Auth::role(), ['owner', 'manager'], true)): ?>
            <form method="post" action="/clients/<?= (int)$client['id'] ?>/delete"
                  onsubmit="return confirm('<?= View::e(addslashes(t('clients.confirm_delete', ['name' => $client['full_name']]))) ?>');">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-danger-ghost"><?= Icon::svg('trash') ?> <?= t('common.delete') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div style="display:grid; grid-template-columns:280px 1fr; gap:1.5rem; align-items:start;">
    <div class="card">
        <?php if ($client['photo']): ?>
            <img src="<?= View::e($client['photo']) ?>" alt="" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:var(--radius-md);margin-bottom:12px; box-shadow:var(--shadow-sm);">
        <?php else: ?>
            <div style="width:100%;aspect-ratio:1;border-radius:var(--radius-md);background:<?= View::avatarGradient($client['full_name']) ?>;color:#fff;display:flex;align-items:center;justify-content:center;font-size:46px;font-weight:800;font-family:var(--font-display);margin-bottom:12px;">
                <?= View::initials($client['full_name']) ?>
            </div>
        <?php endif; ?>

        <p style="font-size:13px;color:var(--ink-secondary);margin:0 0 2px;"><?= t('clients.phone1') ?></p>
        <p style="margin:0 0 10px;"><?= View::e($client['phone1']) ?><?= $client['phone2'] ? ', ' . View::e($client['phone2']) : '' ?></p>

        <?php if ($client['address']): ?>
            <p style="font-size:13px;color:var(--ink-secondary);margin:0 0 2px;"><?= t('clients.address') ?></p>
            <p style="margin:0 0 10px;"><?= View::e($client['address']) ?></p>
        <?php endif; ?>

        <?php if ($client['passport_series'] || $client['passport_number']): ?>
            <p style="font-size:13px;color:var(--ink-secondary);margin:0 0 2px;"><?= t('clients.passport') ?></p>
            <p style="margin:0 0 10px;"><?= View::e($client['passport_series']) ?> <?= View::e($client['passport_number']) ?></p>
        <?php endif; ?>

        <?php if ($client['note']): ?>
            <p style="font-size:13px;color:var(--ink-secondary);margin:0 0 2px;"><?= t('clients.note') ?></p>
            <p style="margin:0;"><?= nl2br(View::e($client['note'])) ?></p>
        <?php endif; ?>

        <?php if ($telegramReady): ?>
            <div style="border-top:1px solid var(--border); margin-top:14px; padding-top:14px;">
                <?php if ($client['telegram_chat_id']): ?>
                    <p style="font-size:13px; margin:0 0 8px;"><span class="badge success"><?= t('clients.telegram_connected') ?></span></p>
                    <form method="post" action="/clients/<?= (int)$client['id'] ?>/remind">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn btn-ghost" style="width:100%; justify-content:center; font-size:13px;">
                            <?= Icon::svg('bell') ?> <?= t('clients.remind_debt') ?>
                        </button>
                    </form>
                <?php elseif ($telegramLink): ?>
                    <p style="font-size:13px; color:var(--ink-secondary); margin:0 0 8px;">
                        <?= t('clients.telegram_not_connected') ?>
                    </p>
                    <div id="qrBox" style="display:flex; justify-content:center; margin-bottom:8px;"></div>
                    <a href="<?= View::e($telegramLink) ?>" target="_blank" style="font-size:12px; word-break:break-all;">
                        <?= View::e($telegramLink) ?>
                    </a>
                    <script src="/assets/js/qr-render.js"></script>
                    <script>
                        // Локальный QR (без интернета). Если не получится — останется текстовая ссылка выше.
                        QrRender.render('#qrBox', <?= json_encode($telegramLink) ?>, { size: 140 });
                    </script>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card">
            <h3><?= t('clients.installments_title') ?></h3>
            <?php if (!$plans): ?>
                <p style="color:var(--ink-secondary);font-size:14px;"><?= t('clients.no_installments') ?></p>
            <?php else: ?>
                <?php foreach ($plans as $p): ?>
                    <?php [$label, $tone] = $statusLabels[$p['status']] ?? [$p['status'], 'warning']; ?>
                    <div style="border:1px solid var(--border); border-radius:var(--radius-md); padding:14px 16px; margin-bottom:12px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <span class="badge <?= $tone ?>"><?= $label ?></span>
                            <span style="font-size:13px; color:var(--ink-secondary);">
                                <?= t('clients.plan_start') ?>: <?= View::e($p['start_date']) ?>, <?= (int)$p['months'] ?> <?= t('common.months_short') ?>
                            </span>
                        </div>
                        <div style="display:flex; justify-content:space-between; align-items:baseline; margin-bottom:10px;">
                            <span style="font-size:14px;"><?= t('clients.plan_total') ?>: <?= View::money($p['total_amount']) ?></span>
                            <span style="font-family:var(--font-display); font-weight:800; font-size:18px;">
                                <?= t('overview.remaining') ?>: <?= View::money($p['remaining']) ?>
                            </span>
                        </div>
                        <?php if (in_array($p['status'], ['active', 'overdue'], true) && $p['overdue']['count'] > 0): ?>
                            <div class="alert alert-danger" style="margin-bottom:10px; font-size:13px;">
                                <?= t('debts.overdue_full', ['count' => $p['overdue']['count'], 'days' => $p['overdue']['days'], 'amount' => View::money($p['overdue']['amount'])]) ?>
                            </div>
                        <?php endif; ?>
                        <?php $sched = $schedules[$p['id']] ?? []; ?>
                        <?php if ($sched): ?>
                            <details style="margin-bottom:10px;">
                                <summary style="cursor:pointer; font-size:13px; color:var(--ink-secondary);"><?= t('schedule.title') ?> (<?= count($sched) ?>)</summary>
                                <table class="data" style="margin-top:8px;">
                                    <thead><tr><th>№</th><th><?= t('schedule.due_date') ?></th><th><?= t('schedule.amount_due') ?></th><th><?= t('schedule.amount_paid') ?></th></tr></thead>
                                    <tbody>
                                    <?php foreach ($sched as $row): ?>
                                        <?php
                                        $rowPaid = (float)$row['amount_paid'] + 0.005 >= (float)$row['amount_due'];
                                        $rowLate = !$rowPaid && $row['due_date'] < date('Y-m-d');
                                        ?>
                                        <tr<?= $rowLate ? ' style="color:var(--danger);"' : '' ?>>
                                            <td style="font-size:13px;"><?= (int)$row['seq'] ?></td>
                                            <td style="font-size:13px;"><?= View::e(date('d.m.Y', strtotime($row['due_date']))) ?></td>
                                            <td style="font-size:13px;"><?= View::money($row['amount_due']) ?></td>
                                            <td style="font-size:13px;"><?= $rowPaid ? '✓' : View::money($row['amount_paid']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </details>
                        <?php endif; ?>

                        <?php if (in_array($p['status'], ['active', 'overdue'], true) && (float)$p['remaining'] > 0): ?>
                            <form method="post" action="/debts/<?= (int)$p['id'] ?>/pay" style="display:flex; gap:8px; margin-bottom:10px; flex-wrap:wrap; align-items:center;">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="redirect" value="/clients/<?= (int)$client['id'] ?>">
                                <input type="number" name="amount" placeholder="<?= t('debts.amount_placeholder') ?>" aria-label="<?= t('debts.amount_placeholder') ?>" min="1" step="any" style="flex:1; min-width:120px;" required>
                                <select name="payment_method" aria-label="<?= t('sales.payment_method_label') ?>" style="width:auto;">
                                    <option value="cash"><?= t('common.cash') ?></option>
                                    <option value="card"><?= t('common.card') ?></option>
                                </select>
                                <input type="text" name="note" placeholder="<?= t('clients.payment_note_placeholder') ?>" aria-label="<?= t('clients.payment_note_placeholder') ?>" style="flex:1; min-width:120px;">
                                <button type="submit" class="btn btn-primary"><?= t('clients.make_payment') ?></button>
                            </form>
                        <?php endif; ?>

                        <?php $payments = $paymentsByPlan[$p['id']] ?? []; ?>
                        <?php if ($payments): ?>
                            <details style="margin-top:6px;">
                                <summary style="cursor:pointer; font-size:13px; color:var(--ink-secondary);">
                                    <?= t('clients.payment_history') ?> (<?= count($payments) ?>)
                                </summary>
                                <table class="data stack-sm" style="margin-top:8px;">
                                    <thead><tr><th><?= t('common.date') ?></th><th><?= t('common.amount') ?></th><th><?= t('clients.received_by') ?></th><th><?= t('clients.for_what') ?></th></tr></thead>
                                    <tbody>
                                    <?php foreach ($payments as $pay): ?>
                                        <tr>
                                            <td style="font-size:13px;"><?= View::e($pay['paid_at']) ?></td>
                                            <td style="font-size:13px;"><?= View::money($pay['amount']) ?><?php if ($pay['kind'] !== 'payment'): ?> <span class="badge"><?= t('ledger.' . $pay['kind']) ?></span><?php endif; ?></td>
                                            <td style="font-size:13px;"><?= View::e($pay['received_by_name'] ?? '—') ?></td>
                                            <td style="font-size:13px; color:var(--ink-secondary);"><?= View::e($pay['note'] ?: '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </details>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3><?= t('clients.purchase_history') ?></h3>
            <?php if (!$sales): ?>
                <p style="color:var(--ink-secondary);font-size:14px;"><?= t('clients.no_purchases') ?></p>
            <?php else: ?>
                <table class="data stack-sm">
                    <thead><tr><th><?= t('sales.receipt') ?></th><th><?= t('common.date') ?></th><th><?= t('sales.type') ?></th><th><?= t('common.amount') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($sales as $s): ?>
                        <tr>
                            <td><?= View::e($s['receipt_number']) ?></td>
                            <td><?= View::e($s['created_at']) ?></td>
                            <td><?= $s['sale_type'] === 'installment' ? t('sales.type_installment') : t('sales.type_cash') ?></td>
                            <td><?= View::money($s['total_amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($_GET['paid_plan']) && ctype_digit((string) $_GET['paid_plan'])): ?>
<script>
    // Тихо, в фоне — страница уже показана, ждать ответ от Telegram не нужно.
    fetch('/debts/<?= (int) $_GET['paid_plan'] ?>/notify-payment', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: '<?= Csrf::token() ?>' }) }).catch(function () {});
</script>
<?php endif; ?>
