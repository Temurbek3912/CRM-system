<?php
/**
 * Панель печати (этап 4.6): формат бумаги + «Печать». Формат запоминается на этом компьютере отдельно для каждого
 * вида документа (у кассы — чековый принтер 58/80 мм, договор — на A4). «Авто» — документ занимает ширину бумаги
 * выбранного в окне печати принтера. Логика — assets/js/print-format.js.
 *
 * @var string $printDoc     вид документа: receipt | schedule | contract
 * @var string $printDefault формат по умолчанию: auto | 58 | 80 | a4
 */
use App\Core\Icon;

$formats = ['auto' => t('print.auto'), '58' => t('print.mm', ['n' => 58]), '80' => t('print.mm', ['n' => 80]), 'a4' => 'A4'];
?>
<div class="print-bar no-print" data-print-doc="<?= htmlspecialchars($printDoc, ENT_QUOTES, 'UTF-8') ?>" data-print-default="<?= htmlspecialchars($printDefault, ENT_QUOTES, 'UTF-8') ?>">
    <span class="print-bar-label" id="printFmtLabel"><?= t('print.paper') ?></span>
    <div class="segmented print-formats" role="radiogroup" aria-labelledby="printFmtLabel">
        <?php foreach ($formats as $value => $label): ?>
            <label><input type="radio" name="print_format" value="<?= $value ?>"> <?= $label ?></label>
        <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-primary" data-print><?= Icon::svg('printer') ?> <?= t('common.print') ?></button>
</div>
<script src="/assets/js/print-format.js"></script>
