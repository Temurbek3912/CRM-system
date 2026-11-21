<?php
/** @var string $content Готовый HTML содержимого страницы (собран во View::render) */
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Icon;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$isActive = function (string $prefix) use ($path): string {
    if ($prefix === '/dashboard') {
        return $path === '/dashboard' ? ' active' : '';
    }
    // «Продажи» (/sales) не должны гореть одновременно с «Новая продажа» (/sales/create).
    if ($prefix === '/sales') {
        return (str_starts_with($path, '/sales') && !str_starts_with($path, '/sales/create')) ? ' active' : '';
    }
    return str_starts_with($path, $prefix) ? ' active' : '';
};

$roleLabels = ['owner' => t('role.owner'), 'manager' => t('role.manager'), 'cashier' => t('role.cashier')];
$roleLabel = $roleLabels[Auth::role() ?? ''] ?? '';
$fullPath = $_SERVER['REQUEST_URI'] ?? '/dashboard';

// Заголовок вкладки: заголовок самой страницы (первый <h1> её содержимого) + название приложения. Раньше он был один на все
// страницы, и скринридер и история браузера их не различали. Страница без <h1> получает прежний общий заголовок.
$pageHeading = '';
$h1Pos = strpos($content, '<h1');
if ($h1Pos !== false) {
    $h1Open = strpos($content, '>', $h1Pos);
    $h1Close = strpos($content, '</h1>', $h1Pos);
    if ($h1Open !== false && $h1Close !== false && $h1Close > $h1Open) {
        $pageHeading = trim(html_entity_decode(strip_tags(substr($content, $h1Open + 1, $h1Close - $h1Open - 1)), ENT_QUOTES, 'UTF-8'));
    }
}
// На главной <h1> — приветствие («Доброе утро, Имя!»): оно меняется в течение дня и не описывает страницу — берём название пункта меню.
if ($path === '/dashboard') {
    $pageHeading = t('nav.home');
}
$brandName = \App\Core\Brand::name();
$documentTitle = $pageHeading !== '' ? $pageHeading . ' — ' . $brandName : $brandName . ' — ' . t('app.tagline');
// Тема (этап 7.1): светлая по умолчанию, тёмная — только если пользователь сам выбрал (users.theme). Тема Windows
// (prefers-color-scheme) не учитывается — решение владельца.
$theme = Auth::theme();
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>"<?= $theme === 'dark' ? ' data-theme="dark"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/partials/head_brand.php'; ?>
    <meta name="theme-color" content="#6d2c5e">
    <title><?= htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<a class="skip-link" href="#main"><?= t('a11y.skip') ?></a>
<div class="app-shell">
    <button type="button" class="menu-toggle" id="menuToggle" aria-label="<?= t('nav.menu') ?>" aria-controls="sidebar" aria-expanded="false"><?= Icon::svg('menu') ?></button>

    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <img src="<?= \App\Core\View::e(\App\Core\Brand::logoUrl()) ?>" alt="">
            <span class="brand-name"><?= \App\Core\View::e($brandName) ?></span>
        </div>
        <button type="button" class="nav-search" data-open-search aria-keyshortcuts="Control+K"><?= Icon::svg('search') ?> <span><?= t('search.short') ?></span> <kbd>Ctrl K</kbd></button>
        <nav>
            <a href="/dashboard" class="<?= $isActive('/dashboard') ?>"><?= Icon::svg('home') ?> <?= t('nav.home') ?></a>
            <div class="nav-divider"></div>
            <a href="/sales/create" class="<?= $isActive('/sales/create') ?>"><?= Icon::svg('cart') ?> <?= t('nav.new_sale') ?></a>
            <a href="/clients" class="<?= $isActive('/clients') ?>"><?= Icon::svg('users') ?> <?= t('nav.clients') ?></a>
            <a href="/products" class="<?= $isActive('/products') ?>"><?= Icon::svg('box') ?> <?= t('nav.products') ?></a>
            <a href="/sales" class="<?= $isActive('/sales') ?>"><?= Icon::svg('receipt') ?> <?= t('nav.sales') ?></a>
            <a href="/debts" class="<?= $isActive('/debts') ?>"><?= Icon::svg('wallet') ?> <?= t('nav.debts') ?></a>
            <a href="/cash" class="<?= $isActive('/cash') ?>"><?= Icon::svg('cash') ?> <?= t('nav.cash') ?></a>
            <div class="nav-divider"></div>
            <?php if (Auth::role() !== 'cashier'): ?>
            <a href="/dashboard/overview" class="<?= $isActive('/dashboard/overview') ?>"><?= Icon::svg('chart') ?> <?= t('nav.income') ?></a>
            <?php endif; ?>
            <?php if (Auth::role() !== 'cashier'): ?>
            <a href="/reports" class="<?= $isActive('/reports') ?>"><?= Icon::svg('chart') ?> <?= t('nav.reports') ?></a>
            <?php endif; ?>
            <?php if (Auth::can('returns.manage')): ?>
            <a href="/returns" class="<?= $isActive('/returns') ?>"><?= Icon::svg('undo') ?> <?= t('nav.returns') ?></a>
            <?php endif; ?>
            <div class="nav-divider"></div>
            <a href="/settings" class="<?= $isActive('/settings') ?>"><?= Icon::svg('gear') ?> <?= t('nav.settings') ?></a>
        </nav>
        <div class="user-box">
            <span class="user-name"><?= htmlspecialchars(Auth::fullName() ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($roleLabel): ?><span class="user-role"><?= $roleLabel ?></span><?php endif; ?>
            <div class="lang-switch">
                <?php foreach (I18n::AVAILABLE as $code => $label): ?>
                    <form method="post" action="/lang/<?= $code ?>" style="display:inline;">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="redirect" value="<?= htmlspecialchars($fullPath, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="<?= I18n::lang() === $code ? 'active' : '' ?>"><?= $code ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
            <form method="post" action="/settings/theme" class="ui-mode" role="group" aria-label="<?= t('theme.switch') ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($fullPath, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" name="theme" value="light" aria-pressed="<?= $theme === 'light' ? 'true' : 'false' ?>" aria-label="<?= t('theme.light') ?>" title="<?= t('theme.light') ?>"><?= Icon::svg('sun') ?></button>
                <button type="submit" name="theme" value="dark" aria-pressed="<?= $theme === 'dark' ? 'true' : 'false' ?>" aria-label="<?= t('theme.dark') ?>" title="<?= t('theme.dark') ?>"><?= Icon::svg('moon') ?></button>
            </form>
            <form method="post" action="/logout" class="logout-form">
                <?= Csrf::field() ?>
                <button type="submit" class="logout-link" title="Alt+Q" aria-keyshortcuts="Alt+Q"><?= Icon::svg('logout') ?> <?= t('nav.logout') ?></button>
            </form>
        </div>
    </aside>

    <main class="main" id="main" tabindex="-1">
        <?php if (!empty($_SESSION['weak_password'])): ?>
            <div class="alert alert-warning" role="alert">
                <?= Icon::svg('alert') ?>
                <span><?= t('security.weak_password') ?> <a href="/settings" style="font-weight:700; text-decoration:underline;"><?= t('security.weak_password_action') ?></a></span>
            </div>
        <?php endif; ?>
        <?php if (in_array($path, ['/dashboard', '/settings'], true) && Auth::role() === 'owner' && Auth::insecureNetworkAccess()): ?>
            <div class="alert alert-warning no-print" role="note">
                <?= Icon::svg('alert') ?>
                <span><?= t('security.http_lan_owner') ?></span>
            </div>
        <?php endif; ?>
        <?php
        // Смена «мягкая» (этап 4): на главной и в «Новой продаже» просим открыть её, но продавать не мешаем.
        $shiftMissing = in_array($path, ['/dashboard', '/sales/create'], true) && Auth::check()
            && (new \App\Services\ShiftService(\App\Core\Database::connection()))->current((int) Auth::branchId()) === null;
        ?>
        <?php if ($shiftMissing): ?>
            <form method="post" action="/cash/open" class="alert alert-warning shift-banner no-print">
                <?= Icon::svg('cash') ?>
                <span><?= t('shift.banner') ?></span>
                <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($path, ENT_QUOTES, 'UTF-8') ?>">
                <label class="sr-only" for="bannerOpening"><?= t('shift.opening_cash') ?></label>
                <input type="text" inputmode="decimal" data-money id="bannerOpening" name="opening_cash" required placeholder="<?= t('shift.opening_short') ?>" class="shift-banner-input">
                <button type="submit" class="btn btn-sm btn-accent"><?= t('shift.banner_btn') ?></button>
            </form>
        <?php endif; ?>
        <?= $content ?>
    </main>
</div>
<?php // Общий поиск (Ctrl+K) — assets/js/search-palette.js; фокус и Escape — dialog.js. ?>
<div class="modal-backdrop search-palette" id="searchPalette" style="display:none;">
    <div class="modal-box">
        <h2 id="searchPaletteTitle" class="sr-only"><?= t('search.title') ?></h2>
        <button type="button" class="modal-close" aria-label="<?= t('common.close') ?>"><?= Icon::svg('x') ?></button>
        <div class="sp-input">
            <?= Icon::svg('search') ?>
            <input type="search" id="spInput" placeholder="<?= t('search.placeholder') ?>" aria-label="<?= t('search.placeholder') ?>"
                   autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="spResults" aria-expanded="false">
        </div>
        <div id="spResults" class="sp-results" role="listbox" aria-label="<?= t('search.title') ?>"></div>
        <div class="sp-foot"><kbd>↑</kbd><kbd>↓</kbd> <?= t('search.foot_choose') ?> · <kbd>Enter</kbd> <?= t('search.foot_open') ?> · <kbd>Esc</kbd> <?= t('common.close') ?></div>
    </div>
</div>
<?php // Сообщения сервера — уведомлениями в углу (assets/js/ui.js: успех исчезает сам, ошибка — по «×»). ?>
<div class="toast-stack">
    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success" role="status"><?= Icon::svg('check') ?> <span><?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger" role="alert"><?= Icon::svg('alert') ?> <span><?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>
</div>
<?= \App\Core\View::data('app-data', [
    // Тексты оверлея веб-камеры (assets/js/webcam-capture.js — статический файл, переводов сам не знает).
    'camera' => [
        'dialog'      => t('common.take_photo'),
        'capture'     => t('camera.capture'),
        'cancel'      => t('common.cancel'),
        'unavailable' => t('camera.unavailable'),
        'denied'      => t('camera.denied'),
    ],
    'ui' => [
        'close'    => t('common.close'),
        'sortHint' => t('ui.sort_hint'),
        'sortBy'   => t('ui.sort_by'),
        'moneyMin' => t('ui.money_min'),
    ],
    'search' => [
        'hint'     => t('search.hint'),
        'nothing'  => t('search.nothing'),
        'failed'   => t('sales.search_failed'),
        'clients'  => t('nav.clients'),
        'products' => t('nav.products'),
        'sales'    => t('search.receipts'),
        'debt'     => t('search.debt'),
        'stock'    => t('search.stock'),
        'noClient' => t('common.no_client'),
        'currency' => t('common.currency'),
    ],
    'idle' => [
        'timeout' => Auth::idleTimeoutSeconds(),
        'warn'    => t('auth.session_warning'),
        'stay'    => t('auth.session_stay'),
    ],
]) ?>
<script src="/assets/js/app.js"></script>
<script src="/assets/js/ui.js"></script>
<script src="/assets/js/search-palette.js"></script>
<script src="/assets/js/dialog.js"></script>
</body>
</html>
