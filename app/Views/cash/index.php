<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array|null $current */
/** @var array|null $totals */
/** @var float $expected */
/** @var array $outside */
/** @var array $history */
/** @var array $overpaid */
?>
<div class="topbar">
    <div>
        <h1><?= t('shift.title') ?></h1>
        <p class="topbar-sub"><?= t('shift.subtitle') ?></p>
    </div>
    <?php if ($current): ?>
    <div class="topbar-actions">
        <a href="/cash/shifts/<?= (int) $current['id'] ?>" class="btn btn-ghost"><?= Icon::svg('receipt') ?> <?= t('shift.x_report') ?></a>
    </div>
    <?php endif; ?>
</div>

<?php $masked = \App\Core\Privacy::masked(); // режим скрытности (этап 7.3): суммы «• • •», должников-переплат нет в HTML ?>
<?php if ($outside['count'] > 0 && !$masked): ?>
<div class="alert alert-warning" role="status"><?= Icon::svg('alert') ?>
    <span><?= t('shift.outside_hint', ['count' => $outside['count'], 'cash' => View::money($outside['cash']), 'card' => View::money($outside['card'])]) ?></span>
</div>
<?php endif; ?>

<?php if (!$current): ?>
<section class="card cash-open-card">
    <div class="card-head"><h2 class="h3"><?= Icon::svg('cash') ?> <?= t('shift.closed_title') ?></h2></div>
    <p class="muted"><?= t('shift.closed_hint') ?></p>
    <?php if (Auth::can('cash.shift')): ?>
    <form method="post" action="/cash/open" class="cash-form">
        <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
        <div class="field">
            <label for="openingCash"><?= t('shift.opening_cash') ?></label>
            <input type="text" inputmode="decimal" data-money id="openingCash" name="opening_cash" required class="input-lg" autofocus>
            <p class="field-hint"><?= t('shift.opening_hint') ?></p>
        </div>
        <div class="field">
            <label for="openNote"><?= t('shift.note') ?></label>
            <input type="text" id="openNote" name="note" maxlength="255">
        </div>
        <button type="submit" class="btn btn-accent btn-lg"><?= Icon::svg('check') ?> <?= t('shift.open') ?></button>
    </form>
    <?php endif; ?>
</section>
<?php else: ?>
<div class="metric-grid metric-grid-compact">
    <div class="metric-card">
        <div class="label"><?= Icon::svg('clock') ?> <?= t('shift.opened_at') ?></div>
        <div class="value"><?= View::e(date('d.m H:i', strtotime($current['opened_at']))) ?></div>
        <div class="metric-sub"><?= View::e($current['opened_by_name'] ?? '—') ?> · <?= t('shift.opening_short') ?> <?= View::money($current['opening_cash']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('cash') ?> <?= t('shift.expected') ?></div>
        <div class="value accent"><?= View::money($expected) ?></div>
        <div class="metric-sub"><?= t('reports.cash_in') ?> <?= View::money($totals['cash']['in']) ?> · <?= t('reports.cash_out') ?> <?= View::money($totals['cash']['out']) ?></div>
    </div>
    <div class="metric-card">
        <div class="label"><?= Icon::svg('card') ?> <?= t('common.card') ?></div>
        <div class="value"><?= View::money($totals['card']['net']) ?></div>
        <div class="metric-sub"><?= t('cashday.moves_count', ['count' => $totals['count']]) ?></div>
    </div>
</div>

<?php if (Auth::can('cash.shift')): // внести, выдать, закрыть смену (этап 7.8) ?>
<div class="cash-forms">
    <section class="card">
        <div class="card-head"><h2 class="h3"><?= Icon::svg('plus') ?> <?= t('shift.cash_in') ?></h2></div>
        <form method="post" action="/cash/move" class="cash-form">
            <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
            <input type="hidden" name="direction" value="in">
            <div class="field">
                <label for="inAmount"><?= t('common.amount') ?></label>
                <input type="text" inputmode="decimal" data-money data-money-min="1" id="inAmount" name="amount" required>
            </div>
            <div class="field">
                <label for="inReason"><?= t('shift.reason') ?></label>
                <select id="inReason" name="reason">
                    <option value="change"><?= t('shift.reason_change') ?></option>
                    <option value="other_in"><?= t('shift.reason_other_in') ?></option>
                </select>
            </div>
            <div class="field">
                <label for="inNote"><?= t('shift.note') ?></label>
                <input type="text" id="inNote" name="note" maxlength="255">
            </div>
            <button type="submit" class="btn btn-ghost"><?= Icon::svg('plus') ?> <?= t('shift.cash_in_btn') ?></button>
        </form>
    </section>

    <?php if (Auth::can('cash.pay_out')): ?>
    <section class="card">
        <div class="card-head"><h2 class="h3"><?= Icon::svg('swap') ?> <?= t('shift.cash_out') ?></h2></div>
        <form method="post" action="/cash/move" class="cash-form">
            <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
            <input type="hidden" name="direction" value="out">
            <div class="field">
                <label for="outAmount"><?= t('common.amount') ?></label>
                <input type="text" inputmode="decimal" data-money data-money-min="1" id="outAmount" name="amount" required>
            </div>
            <div class="field">
                <label for="outReason"><?= t('shift.reason') ?></label>
                <select id="outReason" name="reason">
                    <option value="expense"><?= t('shift.reason_expense') ?></option>
                    <option value="collection"><?= t('shift.reason_collection') ?></option>
                    <option value="other_out"><?= t('shift.reason_other_out') ?></option>
                </select>
            </div>
            <div class="field">
                <label for="outNote"><?= t('shift.note_required') ?></label>
                <input type="text" id="outNote" name="note" maxlength="255" required>
            </div>
            <button type="submit" class="btn btn-ghost"><?= Icon::svg('swap') ?> <?= t('shift.cash_out_btn') ?></button>
        </form>
    </section>
    <?php endif; ?>

    <section class="card cash-close-card">
        <div class="card-head"><h2 class="h3"><?= Icon::svg('check') ?> <?= t('shift.close_title') ?></h2></div>
        <form method="post" action="/cash/close" class="cash-form">
            <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
            <div class="field">
                <label for="countedCash"><?= t('shift.counted') ?></label>
                <input type="text" inputmode="decimal" data-money id="countedCash" name="counted_cash" required class="input-lg">
                <p class="field-hint"><?= t('shift.counted_hint') ?></p>
            </div>
            <div class="field">
                <label for="closeNote"><?= t('shift.note') ?></label>
                <input type="text" id="closeNote" name="note" maxlength="255">
            </div>
            <button type="submit" class="btn btn-accent"><?= Icon::svg('receipt') ?> <?= t('shift.close') ?></button>
        </form>
    </section>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($masked): ?>
<?php require __DIR__ . '/../partials/privacy_veil.php'; ?>
<?php elseif ($overpaid): ?>
<section class="card">
    <div class="card-head"><h2 class="h3"><?= Icon::svg('undo') ?> <?= t('shift.overpaid_title') ?></h2></div>
    <p class="muted"><?= t('shift.overpaid_hint') ?></p>
    <div class="table-scroll">
    <table class="data dense stack-sm">
        <thead><tr><th><?= t('common.client') ?></th><th><?= t('shift.receipt') ?></th><th class="num"><?= t('shift.overpaid') ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($overpaid as $o): ?>
            <tr>
                <td data-label="<?= t('common.client') ?>"><a href="/clients/<?= $o['client_id'] ?>"><?= View::e($o['client_name']) ?></a></td>
                <td data-label="<?= t('shift.receipt') ?>"><?= View::e($o['receipt_number']) ?></td>
                <td class="num" data-label="<?= t('shift.overpaid') ?>"><strong><?= View::money($o['overpaid']) ?></strong></td>
                <td>
                    <form method="post" action="/cash/payout/<?= $o['plan_id'] ?>" class="inline-form" data-confirm="<?= View::e(t('shift.payout_confirm', ['amount' => View::money($o['overpaid']), 'name' => $o['client_name']])) ?>">
                        <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
                        <label class="sr-only" for="payoutMethod<?= $o['plan_id'] ?>"><?= t('sales.payment_method_label') ?></label>
                        <select name="method" id="payoutMethod<?= $o['plan_id'] ?>">
                            <option value="cash"><?= t('common.cash') ?></option>
                            <option value="card"><?= t('common.card') ?></option>
                        </select>
                        <button type="submit" class="btn btn-ghost btn-sm"><?= t('shift.payout') ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>

<?php if (Auth::can('cash.history')): ?>
<section class="card">
    <div class="card-head"><h2 class="h3"><?= Icon::svg('calendar') ?> <?= t('shift.history') ?></h2></div>
    <?php if (!$history): ?>
        <?= View::emptyState('cash', t('shift.history_empty')) ?>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data dense stack-sm">
        <thead><tr>
            <th>№</th><th><?= t('shift.opened_at') ?></th><th><?= t('shift.closed_at') ?></th>
            <th class="num"><?= t('shift.opening_short') ?></th><th class="num"><?= t('shift.expected_short') ?></th>
            <th class="num"><?= t('shift.counted_short') ?></th><th class="num"><?= t('shift.difference') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <?php $diff = $h['difference'] !== null ? (float) $h['difference'] : null; ?>
            <tr class="<?= $diff !== null && abs($diff) >= 0.005 ? 'row-warning' : '' ?>">
                <td data-label="№"><a href="/cash/shifts/<?= (int) $h['id'] ?>"><?= (int) $h['id'] ?></a></td>
                <td data-label="<?= t('shift.opened_at') ?>"><?= View::e(date('d.m.Y H:i', strtotime($h['opened_at']))) ?> · <?= View::e($h['opened_by_name'] ?? '—') ?></td>
                <td data-label="<?= t('shift.closed_at') ?>"><?= $h['closed_at'] ? View::e(date('d.m.Y H:i', strtotime($h['closed_at']))) . ' · ' . View::e($h['closed_by_name'] ?? '—') : '<span class="badge success">' . t('shift.is_open') . '</span>' ?></td>
                <td class="num" data-label="<?= t('shift.opening_short') ?>"><?= View::money($h['opening_cash']) ?></td>
                <td class="num" data-label="<?= t('shift.expected_short') ?>"><?= $h['expected_cash'] !== null ? View::money($h['expected_cash']) : '—' ?></td>
                <td class="num" data-label="<?= t('shift.counted_short') ?>"><?= $h['counted_cash'] !== null ? View::money($h['counted_cash']) : '—' ?></td>
                <td class="num" data-label="<?= t('shift.difference') ?>"><?= $diff === null ? '—' : '<span class="' . ($diff < -0.004 ? 'text-danger' : '') . '">' . ($diff > 0.004 ? '+' : '') . View::money($diff) . '</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>
