<?php
/**
 * Настройки → «Доступ с телефона» (этап 7.9, макет 11): пока только объяснение, как сейчас. Включение по Wi-Fi,
 * QR-код и «Разрешить» новое устройство — пункт 7.14 (там меняется логика лаунчера).
 */
use App\Core\Auth;
use App\Core\Icon;
?>
<div class="set-pane">
    <div class="ui-card set-card set-card--narrow set-big">
        <span class="set-big__ico" aria-hidden="true"><?= Icon::svg('wifi') ?></span>
        <div>
            <h2 class="set-h"><?= t('set.phone_title') ?></h2>
            <p class="rp-muted"><?= t('set.phone_now') ?></p>
            <?php if (Auth::insecureNetworkAccess()): ?>
                <p class="ui-chip ui-chip--warn settings-notice" role="note"><?= Icon::svg('alert') ?> <span><?= t('security.http_lan_owner') ?></span></p>
            <?php else: ?>
                <p><span class="ui-chip ui-chip--sm ui-chip--ok"><?= Icon::svg('check') ?> <?= t('set.phone_local') ?></span></p>
            <?php endif; ?>
        </div>
    </div>
</div>
