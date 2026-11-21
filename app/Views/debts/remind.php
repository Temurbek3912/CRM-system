<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var string $group */
/** @var array $rows */
/** @var bool $botReady */
/** @var bool $workerOn */
/** @var int $pending */
/** @var array|null $result */

$tabs = ['overdue' => t('remind.group_overdue'), 'today' => t('remind.group_today'), 'week' => t('remind.group_week')];
$amountField = ['overdue' => 'overdue_amount', 'today' => 'today_amount', 'week' => 'week_amount'][$group];
$withTg = array_filter($rows, fn($r) => !empty($r['telegram_chat_id']) && !$r['reminded_today']);
$noTg = array_filter($rows, fn($r) => empty($r['telegram_chat_id']));
$done = array_filter($rows, fn($r) => !empty($r['telegram_chat_id']) && $r['reminded_today']);
?>
<div class="topbar">
    <div>
        <h1><?= t('remind.title') ?></h1>
        <p class="topbar-sub"><?= t('remind.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/clients/debts" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('nav.debts') ?></a>
    </div>
</div>

<?php if ($result): ?>
<div class="alert alert-success" role="status"><?= Icon::svg('check') ?>
    <span><?= t('remind.result', ['queued' => $result['queued'], 'skipped' => $result['skipped'], 'none' => $result['no_telegram']]) ?></span>
</div>
<?php endif; ?>
<?php if (!$botReady): ?>
<div class="alert alert-warning" role="alert"><?= Icon::svg('alert') ?> <span><?= t('remind.no_bot') ?></span></div>
<?php elseif ($pending > 0): ?>
<p class="muted"><?= t($workerOn ? 'remind.pending_worker' : 'remind.pending_page', ['n' => $pending]) ?></p>
<?php endif; ?>

<div class="pill-toggle remind-tabs" role="tablist">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="/debts/mass?group=<?= $key ?>" class="<?= $key === $group ? 'active' : '' ?>" <?= $key === $group ? 'aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
</div>

<section class="card">
    <div class="card-head remind-head">
        <p><?= t('remind.summary', ['send' => count($withTg), 'done' => count($done), 'none' => count($noTg)]) ?></p>
        <?php if ($botReady && $withTg): ?>
        <form method="post" action="/debts/mass" data-confirm="<?= View::e(t('remind.confirm', ['n' => count($withTg)])) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="group" value="<?= View::e($group) ?>">
            <button type="submit" class="btn btn-accent"><?= Icon::svg('bell') ?> <?= t('remind.send', ['n' => count($withTg)]) ?></button>
        </form>
        <?php endif; ?>
    </div>
    <?php if (!$rows): ?>
        <?= View::emptyState('check', t('remind.empty')) ?>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data dense stack-sm">
        <thead><tr>
            <th><?= t('common.client') ?></th><th><?= t('remind.phone') ?></th>
            <th class="num"><?= t('common.amount') ?></th><th><?= t('remind.date') ?></th><th><?= t('remind.status') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <?php $date = $group === 'overdue' ? $r['overdue_since'] : ($group === 'today' ? date('Y-m-d') : $r['next_date']); ?>
            <tr class="<?= empty($r['telegram_chat_id']) ? 'row-warning' : '' ?>">
                <td data-label="<?= t('common.client') ?>"><a href="/clients/<?= (int) $r['id'] ?>"><?= View::e($r['full_name']) ?></a></td>
                <td data-label="<?= t('remind.phone') ?>"><?php $tel = preg_replace('/[^\d+]/', '', (string) $r['phone1']); ?><?= $tel !== '' ? '<a href="tel:' . View::e($tel) . '" class="tel-link">' . View::e($r['phone1']) . '</a>' : '—' ?></td>
                <td class="num" data-label="<?= t('common.amount') ?>"><?= View::money($r[$amountField]) ?></td>
                <td data-label="<?= t('remind.date') ?>"><?= $date ? View::e(date('d.m.Y', strtotime($date))) : '—' ?></td>
                <td data-label="<?= t('remind.status') ?>">
                    <?php if (empty($r['telegram_chat_id'])): ?><span class="badge warning"><?= t('remind.st_call') ?></span>
                    <?php elseif ($r['reminded_today']): ?><span class="badge"><?= t('remind.st_done') ?></span>
                    <?php else: ?><span class="badge success"><?= t('remind.st_send') ?></span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
