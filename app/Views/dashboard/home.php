<?php
use App\Core\Auth;
use App\Core\Icon;

$hour = (int) date('G');
if ($hour < 6) {
    $greeting = t('greeting.night');
} elseif ($hour < 12) {
    $greeting = t('greeting.morning');
} elseif ($hour < 18) {
    $greeting = t('greeting.day');
} else {
    $greeting = t('greeting.evening');
}

$monthNum = (int) date('n');
$today = (int) date('j') . ' ' . t('month.' . $monthNum);

$firstName = trim(explode(' ', Auth::fullName() ?? '')[0] ?? '');
?>
<div class="home-hero">
    <div class="eyebrow"><?= $today ?></div>
    <h1><?= $greeting ?><?= $firstName ? ', ' . htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') : '' ?>!</h1>
    <p><?= t('home.subtitle') ?></p>
</div>

<div class="tile-grid">
    <a href="/sales/create" class="tile tile-primary">
        <div class="tile-icon"><?= Icon::svg('cart') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.new_sale') ?></div>
            <div class="tile-sub"><?= t('home.tile.new_sale_sub') ?></div>
        </div>
    </a>

    <a href="/clients" class="tile">
        <div class="tile-icon tone-plum"><?= Icon::svg('users') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.clients') ?></div>
            <div class="tile-sub"><?= t('home.tile.clients_sub') ?></div>
        </div>
    </a>

    <a href="/clients/create" class="tile">
        <div class="tile-icon tone-plum"><?= Icon::svg('user-plus') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.add_client') ?></div>
            <div class="tile-sub"><?= t('home.tile.add_client_sub') ?></div>
        </div>
    </a>

    <a href="/products" class="tile">
        <div class="tile-icon tone-blue"><?= Icon::svg('box') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.products') ?></div>
            <div class="tile-sub"><?= t('home.tile.products_sub') ?></div>
        </div>
    </a>

    <a href="/debts" class="tile">
        <div class="tile-icon tone-danger"><?= Icon::svg('wallet') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.debts') ?></div>
            <div class="tile-sub"><?= t('home.tile.debts_sub') ?></div>
        </div>
    </a>

    <?php if (Auth::role() !== 'cashier'): ?>
    <a href="/dashboard/overview" class="tile">
        <div class="tile-icon tone-success"><?= Icon::svg('chart') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.income') ?></div>
            <div class="tile-sub"><?= t('home.tile.income_sub') ?></div>
        </div>
    </a>
    <?php endif; ?>

    <?php if (\App\Core\Auth::can('returns.manage')): ?>
    <a href="/returns" class="tile">
        <div class="tile-icon tone-warning"><?= Icon::svg('undo') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.returns') ?></div>
            <div class="tile-sub"><?= t('home.tile.returns_sub') ?></div>
        </div>
    </a>
    <?php endif; ?>

    <a href="/settings" class="tile">
        <div class="tile-icon tone-ink"><?= Icon::svg('gear') ?></div>
        <div>
            <div class="tile-label"><?= t('home.tile.settings') ?></div>
            <div class="tile-sub"><?= t('home.tile.settings_sub') ?></div>
        </div>
    </a>
</div>
