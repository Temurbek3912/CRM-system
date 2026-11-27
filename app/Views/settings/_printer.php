<?php
/**
 * Настройки → «Принтер и наклейки» (этап 7.9): где что печатается сейчас. Один принтер и размеры «в одном месте» —
 * пункт 7.12; пока бумага выбирается на самом документе и запоминается на этом компьютере (print-format.js).
 */
use App\Core\Auth;
use App\Core\Icon;
?>
<div class="set-pane">
    <div class="ui-card set-card set-card--narrow">
        <h2 class="set-h"><?= Icon::svg('receipt') ?> <?= t('set.printer_receipt') ?></h2>
        <p class="rp-muted"><?= t('set.printer_receipt_hint') ?></p>
        <ul class="set-list">
            <li><b><?= t('set.printer_doc_receipt') ?></b><span><?= t('set.printer_doc_receipt_sub') ?></span></li>
            <li><b><?= t('set.printer_doc_contract') ?></b><span><?= t('set.printer_doc_contract_sub') ?></span></li>
            <li><b><?= t('set.printer_doc_z') ?></b><span><?= t('set.printer_doc_z_sub') ?></span></li>
        </ul>
    </div>
    <div class="ui-card set-card set-card--narrow">
        <h2 class="set-h"><?= Icon::svg('barcode') ?> <?= t('set.printer_labels') ?></h2>
        <p class="rp-muted"><?= t('set.printer_labels_hint') ?></p>
        <?php if (Auth::can('labels.print')): ?>
            <a class="ui-btn" href="/barcodes"><?= Icon::svg('barcode') ?> <?= t('ui.barcodes') ?></a>
        <?php endif; ?>
    </div>
</div>
