<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Icon;
use App\Core\View;
/** @var array $errors */
/** @var array $old */
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/../partials/head_brand.php'; ?>
    <meta name="theme-color" content="#6d2c5e">
    <title><?= t('setup.title') ?> — <?= \App\Core\View::e(\App\Core\Brand::name()) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="login-screen">
    <div class="login-shell">
        <div class="login-brand">
            <img src="<?= \App\Core\View::e(\App\Core\Brand::logoUrl()) ?>" alt="">
            <div class="brand-name"><?= \App\Core\View::e(\App\Core\Brand::name()) ?></div>
            <div class="tagline">
                <h2><?= t('setup.tagline_h') ?></h2>
                <p><?= t('setup.tagline_p') ?></p>
            </div>
        </div>

        <div class="login-panel">
            <div class="login-lang-switch">
                <?php foreach (I18n::AVAILABLE as $code => $label): ?>
                    <form method="post" action="/lang/<?= $code ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="redirect" value="/setup">
                        <button type="submit" class="<?= I18n::lang() === $code ? 'active' : '' ?>"><?= $code ?></button>
                    </form>
                <?php endforeach; ?>
            </div>

            <h1><?= t('setup.title') ?></h1>
            <p class="login-sub"><?= t('setup.subtitle') ?></p>

            <?php if ($errors): ?>
                <div class="alert alert-danger" role="alert"><?= Icon::svg('alert') ?> <?= View::e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <form method="post" action="/setup">
                <?= Csrf::field() ?>

                <div class="field">
                    <label for="shop_name"><?= t('setup.shop_name') ?></label>
                    <input type="text" id="shop_name" name="shop_name" value="<?= View::e($old['shop_name'] ?? '') ?>" required maxlength="100" autofocus autocomplete="organization" aria-describedby="shop-name-hint">
                    <p id="shop-name-hint" class="field-hint"><?= t('setup.shop_name_hint') ?></p>
                </div>
                <div class="field">
                    <label for="full_name"><?= t('setup.full_name') ?></label>
                    <input type="text" id="full_name" name="full_name" value="<?= View::e($old['full_name'] ?? '') ?>" required autocomplete="name">
                </div>
                <div class="field">
                    <label for="username"><?= t('login.username') ?></label>
                    <input type="text" id="username" name="username" value="<?= View::e($old['username'] ?? '') ?>" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9_.]{3,50}" autocomplete="username" aria-describedby="username-hint">
                    <p id="username-hint" class="field-hint"><?= t('setup.username_hint') ?></p>
                </div>
                <div class="field">
                    <label for="password"><?= t('login.password') ?></label>
                    <input type="password" id="password" name="password" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>" autocomplete="new-password" aria-describedby="password-hint">
                    <p id="password-hint" class="field-hint"><?= t('setup.password_hint', ['n' => Auth::MIN_PASSWORD_LENGTH]) ?></p>
                </div>
                <div class="field">
                    <label for="password_confirm"><?= t('setup.password_confirm') ?></label>
                    <input type="password" id="password_confirm" name="password_confirm" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block"><?= t('setup.submit') ?></button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
