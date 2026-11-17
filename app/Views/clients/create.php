<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $errors */
/** @var array $old */
?>
<div class="topbar">
    <div>
        <h1><?= t('clients.new_title') ?></h1>
        <p class="topbar-sub"><?= t('clients.new_sub') ?></p>
    </div>
</div>

<div class="card" style="max-width:520px;">
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="/clients" enctype="multipart/form-data">
        <?= Csrf::field() ?>

        <div class="field">
            <label for="full_name"><?= t('clients.full_name') ?></label>
            <input type="text" id="full_name" name="full_name" required value="<?= View::e($old['full_name'] ?? '') ?>">
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="phone1"><?= t('clients.phone1') ?></label>
                <input type="tel" id="phone1" name="phone1" placeholder="+998 90 000-00-00" required value="<?= View::e($old['phone1'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="phone2"><?= t('clients.phone2') ?></label>
                <input type="tel" id="phone2" name="phone2" value="<?= View::e($old['phone2'] ?? '') ?>">
            </div>
        </div>

        <div id="duplicateWarning"></div>

        <div class="field">
            <label for="address"><?= t('clients.address') ?></label>
            <input type="text" id="address" name="address" value="<?= View::e($old['address'] ?? '') ?>">
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="passport_series"><?= t('clients.passport_series') ?></label>
                <input type="text" id="passport_series" name="passport_series" maxlength="5" value="<?= View::e($old['passport_series'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="passport_number"><?= t('clients.passport_number') ?></label>
                <input type="text" id="passport_number" name="passport_number" value="<?= View::e($old['passport_number'] ?? '') ?>">
            </div>
        </div>

        <div class="field">
            <label for="photo"><?= t('clients.photo_optional') ?></label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            <button type="button" id="webcamBtn" class="btn btn-ghost" style="margin-top:8px;">
                <?= Icon::svg('camera') ?> <?= t('common.take_photo') ?>
            </button>
            <div id="webcamPreview"></div>
        </div>

        <div class="field">
            <label for="language"><?= t('clients.language_label') ?></label>
            <select id="language" name="language">
                <?php $selectedLang = $old['language'] ?? \App\Core\I18n::lang(); ?>
                <?php foreach (\App\Core\I18n::AVAILABLE as $langCode => $langName): ?>
                    <option value="<?= View::e($langCode) ?>"<?= $selectedLang === $langCode ? ' selected' : '' ?>><?= View::e($langName) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field-hint"><?= t('clients.language_hint') ?></p>
        </div>

        <div class="field">
            <label for="note"><?= t('clients.note') ?></label>
            <textarea id="note" name="note" rows="2"><?= View::e($old['note'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="btn btn-primary btn-lg"><?= Icon::svg('check') ?> <?= t('common.save') ?></button>
        <a href="/clients" class="btn btn-ghost"><?= t('common.cancel') ?></a>
    </form>
</div>

<script src="/assets/js/webcam-capture.js"></script>
<script>initWebcamCapture('photo', 'webcamBtn', 'webcamPreview');</script>

<script>
(function () {
    var nameInput = document.getElementById('full_name');
    var phoneInput = document.getElementById('phone1');
    var box = document.getElementById('duplicateWarning');
    var debounceTimer;
    var msgDuplicate = <?= json_encode(t('clients.duplicate_warning')) ?>;

    function esc(s) {
        var div = document.createElement('div');
        div.textContent = String(s == null ? '' : s);
        return div.innerHTML;
    }

    function check() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            var name = nameInput.value.trim();
            var phone = phoneInput.value.trim();
            if (name.length < 3 && !phone) { box.innerHTML = ''; return; }

            fetch('/clients/check-duplicate?name=' + encodeURIComponent(name) + '&phone=' + encodeURIComponent(phone))
                .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
                .catch(function () { return null; })   // проверка дубликатов — подсказка, без неё карточку тоже можно создать
                .then(function (items) {
                    if (items === null) { return; }
                    if (!items.length) { box.innerHTML = ''; return; }
                    var list = items.map(function (c) {
                        return '<a href="/clients/' + c.id + '" target="_blank">' + esc(c.full_name) + ', ' + esc(c.phone1) + '</a>';
                    }).join('<br>');
                    box.innerHTML = '<div class="alert alert-danger" style="margin-bottom:1rem;">' +
                        msgDuplicate + '<br>' + list + '</div>';
                });
        }, 400);
    }

    nameInput.addEventListener('input', check);
    phoneInput.addEventListener('input', check);
})();
</script>
