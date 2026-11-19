<?php
use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Icon;
use App\Core\View;
/** @var string|null $error */
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/../partials/head_brand.php'; ?>
    <meta name="theme-color" content="#6d2c5e">
    <title><?= t('login.title') ?> — <?= \App\Core\View::e(\App\Core\Brand::name()) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="login-screen">
    <div class="login-shell">
        <div class="login-brand">
            <img src="<?= \App\Core\View::e(\App\Core\Brand::logoUrl()) ?>" alt="">
            <div class="brand-name"><?= \App\Core\View::e(\App\Core\Brand::name()) ?></div>
            <div class="tagline">
                <h2><?= t('login.tagline_h') ?></h2>
                <p><?= t('login.tagline_p') ?></p>
            </div>
        </div>

        <div class="login-panel">
            <div class="login-lang-switch">
                <?php foreach (I18n::AVAILABLE as $code => $label): ?>
                    <form method="post" action="/lang/<?= $code ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="redirect" value="/login">
                        <button type="submit" class="<?= I18n::lang() === $code ? 'active' : '' ?>"><?= $code ?></button>
                    </form>
                <?php endforeach; ?>
            </div>

            <h1><?= t('login.title') ?></h1>
            <p class="login-sub"><?= t('login.subtitle') ?></p>

            <?php if (\App\Core\Auth::insecureNetworkAccess()): ?>
                <div class="alert alert-warning" role="note"><?= Icon::svg('alert') ?> <span><?= t('security.http_lan_login') ?></span></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="/login">
                <?= Csrf::field() ?>

                <div class="field">
                    <label for="username"><?= t('login.username') ?></label>
                    <input type="text" id="username" name="username" placeholder="<?= t('login.username_placeholder') ?>" required autofocus autocomplete="username">
                </div>
                <div class="field">
                    <label for="password"><?= t('login.password') ?></label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block"><?= t('login.submit') ?></button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
