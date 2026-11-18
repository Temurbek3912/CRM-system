<?php
use App\Core\Broadcasts;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var int $recipients */
/** @var string|null $nextAt */
/** @var array $history */
/** @var bool $botReady */
/** @var array|null $old */
/** @var array $templates */

$kind = $old['kind'] ?? 'arrival';
$kindLabels = ['arrival' => t('broadcast.kind_arrival'), 'promo' => t('broadcast.kind_promo')];
?>
<div class="topbar">
    <div>
        <h1><?= t('broadcast.title') ?></h1>
        <p class="topbar-sub"><?= t('broadcast.subtitle') ?></p>
    </div>
    <div class="topbar-actions">
        <a href="/clients" class="btn btn-ghost"><?= Icon::svg('chevron-left') ?> <?= t('nav.clients') ?></a>
    </div>
</div>

<?php if (!$botReady): ?>
<div class="alert alert-warning" role="alert"><?= Icon::svg('alert') ?> <span><?= t('remind.no_bot') ?></span></div>
<?php endif; ?>

<section class="card broadcast-card">
    <p><?= t('broadcast.recipients', ['n' => $recipients]) ?></p>
    <p class="field-hint"><?= t('broadcast.rules', ['days' => Broadcasts::MIN_DAYS]) ?></p>
    <?php if ($nextAt): ?>
        <div class="alert alert-warning" role="status"><?= Icon::svg('clock') ?> <span><?= t('broadcast.next_at', ['date' => date('d.m.Y H:i', strtotime($nextAt))]) ?></span></div>
    <?php else: ?>
    <form method="post" action="/broadcast" class="broadcast-form" data-confirm="<?= View::e(t('broadcast.confirm', ['n' => $recipients])) ?>">
        <?= Csrf::field() ?>
        <fieldset class="field segmented-field">
            <legend><?= t('broadcast.kind') ?></legend>
            <div class="segmented">
                <?php foreach ($kindLabels as $k => $label): ?>
                    <label class="<?= $k === $kind ? 'active' : '' ?>"><input type="radio" name="kind" value="<?= $k ?>" <?= $k === $kind ? 'checked' : '' ?> data-broadcast-kind> <?= $label ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="field">
            <label for="textRu"><?= t('broadcast.text_ru') ?></label>
            <textarea id="textRu" name="text_ru" rows="4" maxlength="<?= Broadcasts::MAX_LENGTH ?>"><?= View::e($old['text_ru'] ?? $templates[$kind]['ru']) ?></textarea>
        </div>
        <div class="field">
            <label for="textUz"><?= t('broadcast.text_uz') ?></label>
            <textarea id="textUz" name="text_uz" rows="4" maxlength="<?= Broadcasts::MAX_LENGTH ?>"><?= View::e($old['text_uz'] ?? $templates[$kind]['uz']) ?></textarea>
            <p class="field-hint"><?= t('broadcast.text_hint') ?></p>
        </div>
        <button type="submit" class="btn btn-accent" <?= ($recipients === 0 || !$botReady) ? 'disabled' : '' ?>><?= Icon::svg('bell') ?> <?= t('broadcast.send', ['n' => $recipients]) ?></button>
    </form>
    <?= View::data('broadcast-data', ['templates' => $templates]) ?>
    <script src="/assets/js/pages/broadcast.js"></script>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head"><h2 class="h3"><?= Icon::svg('calendar') ?> <?= t('broadcast.history') ?></h2></div>
    <?php if (!$history): ?>
        <?= View::emptyState('bell', t('broadcast.history_empty')) ?>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data dense stack-sm">
        <thead><tr><th><?= t('remind.date') ?></th><th><?= t('broadcast.kind') ?></th><th><?= t('broadcast.text') ?></th><th class="num"><?= t('broadcast.delivered') ?></th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr>
                <td data-label="<?= t('remind.date') ?>"><?= View::e(date('d.m.Y H:i', strtotime($h['created_at']))) ?><br><span class="muted"><?= View::e($h['author'] ?? '') ?></span></td>
                <td data-label="<?= t('broadcast.kind') ?>"><?= $kindLabels[$h['kind']] ?? View::e($h['kind']) ?></td>
                <td data-label="<?= t('broadcast.text') ?>"><?= nl2br(View::e(mb_strimwidth((string) $h['text_ru'], 0, 140, '…'))) ?></td>
                <td class="num" data-label="<?= t('broadcast.delivered') ?>"><?= (int) $h['sent'] ?> / <?= (int) $h['recipients'] ?><?= (int) $h['queued'] > 0 ? '<br><span class="muted">' . t('broadcast.queued', ['n' => (int) $h['queued']]) . '</span>' : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
