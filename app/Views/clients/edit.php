<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $client */
/** @var array $errors */
?>
<div class="topbar"><h1><?= t('clients.edit_title') ?></h1></div>

<div class="card" style="max-width:520px;">
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
    <?php endforeach; ?>

    <?php if (!empty($client['photo'])): ?>
        <img src="<?= View::e($client['photo']) ?>" alt="" style="width:88px;height:88px;border-radius:50%;object-fit:cover;margin-bottom:1rem; box-shadow:var(--shadow-sm);">
    <?php else: ?>
        <div style="width:88px;height:88px;border-radius:50%;background:<?= View::avatarGradient($client['full_name']) ?>;color:#fff;display:flex;align-items:center;justify-content:center;font-size:30px;font-weight:800;font-family:var(--font-display);margin-bottom:1rem;">
            <?= View::initials($client['full_name']) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/clients/<?= (int)$client['id'] ?>/update" enctype="multipart/form-data">
        <?= Csrf::field() ?>

        <div class="field">
            <label for="full_name"><?= t('clients.full_name') ?></label>
            <input type="text" id="full_name" name="full_name" required value="<?= View::e($client['full_name']) ?>">
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="phone1"><?= t('clients.phone1') ?></label>
                <input type="tel" id="phone1" name="phone1" required value="<?= View::e($client['phone1']) ?>">
            </div>
            <div class="field">
                <label for="phone2"><?= t('clients.phone2') ?></label>
                <input type="tel" id="phone2" name="phone2" value="<?= View::e($client['phone2']) ?>">
            </div>
        </div>

        <div class="field">
            <label for="address"><?= t('clients.address') ?></label>
            <input type="text" id="address" name="address" value="<?= View::e($client['address']) ?>">
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="field">
                <label for="passport_series"><?= t('clients.passport_series') ?></label>
                <input type="text" id="passport_series" name="passport_series" maxlength="5" value="<?= View::e($client['passport_series']) ?>">
            </div>
            <div class="field">
                <label for="passport_number"><?= t('clients.passport_number') ?></label>
                <input type="text" id="passport_number" name="passport_number" value="<?= View::e($client['passport_number']) ?>">
            </div>
        </div>

        <div class="field">
            <label for="photo"><?= t('clients.photo_replace') ?></label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            <button type="button" id="webcamBtn" class="btn btn-ghost" style="margin-top:8px;">
                <?= Icon::svg('camera') ?> <?= t('common.take_photo') ?>
            </button>
            <div id="webcamPreview"></div>
        </div>

        <div class="field">
            <label for="language"><?= t('clients.language_label') ?></label>
            <select id="language" name="language">
                <?php $selectedLang = \App\Core\I18n::normalize($client['language'] ?? null); ?>
                <?php foreach (\App\Core\I18n::AVAILABLE as $langCode => $langName): ?>
                    <option value="<?= View::e($langCode) ?>"<?= $selectedLang === $langCode ? ' selected' : '' ?>><?= View::e($langName) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field-hint"><?= t('clients.language_hint') ?></p>
        </div>

        <div class="field">
            <label for="note"><?= t('clients.note') ?></label>
            <textarea id="note" name="note" rows="2"><?= View::e($client['note']) ?></textarea>
        </div>

        <?php if (Auth::can('clients.credit_limit')): ?>
        <div class="field">
            <label for="creditLimit"><?= t('rating.limit_field') ?></label>
            <input type="text" inputmode="decimal" data-money id="creditLimit" name="credit_limit"
                   value="<?= ($client['credit_limit'] ?? null) === null || $client['credit_limit'] === '' ? '' : View::e(View::moneyInput($client['credit_limit'])) ?>">
            <p class="field-hint"><?= t('rating.limit_field_hint') ?></p>
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary btn-lg"><?= Icon::svg('check') ?> <?= t('common.save') ?></button>
        <a href="/clients/<?= (int)$client['id'] ?>" class="btn btn-ghost"><?= t('common.cancel') ?></a>
    </form>
</div>

<script src="/assets/js/webcam-capture.js"></script>
<script src="/assets/js/pages/client-form.js"></script>
