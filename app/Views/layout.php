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
$documentTitle = $pageHeading !== '' ? $pageHeading . ' — Made in Moda' : 'Made in Moda — ' . t('app.tagline');
?>
<!doctype html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/img/app-icon-192.png">
    <link rel="manifest" href="/manifest.json">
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
            <img src="/assets/img/logo.gif" alt="Made in Moda">
        </div>
        <nav>
            <a href="/dashboard" class="<?= $isActive('/dashboard') ?>"><?= Icon::svg('home') ?> <?= t('nav.home') ?></a>
            <div class="nav-divider"></div>
            <a href="/sales/create" class="<?= $isActive('/sales/create') ?>"><?= Icon::svg('cart') ?> <?= t('nav.new_sale') ?></a>
            <a href="/clients" class="<?= $isActive('/clients') ?>"><?= Icon::svg('users') ?> <?= t('nav.clients') ?></a>
            <a href="/products" class="<?= $isActive('/products') ?>"><?= Icon::svg('box') ?> <?= t('nav.products') ?></a>
            <a href="/sales" class="<?= $isActive('/sales') ?>"><?= Icon::svg('receipt') ?> <?= t('nav.sales') ?></a>
            <a href="/debts" class="<?= $isActive('/debts') ?>"><?= Icon::svg('wallet') ?> <?= t('nav.debts') ?></a>
            <div class="nav-divider"></div>
            <?php if (Auth::role() !== 'cashier'): ?>
            <a href="/dashboard/overview" class="<?= $isActive('/dashboard/overview') ?>"><?= Icon::svg('chart') ?> <?= t('nav.income') ?></a>
            <?php endif; ?>
            <?php if (Auth::role() !== 'cashier'): ?>
            <a href="/reports" class="<?= $isActive('/reports') ?>"><?= Icon::svg('chart') ?> <?= t('nav.reports') ?></a>
            <?php endif; ?>
            <a href="/returns" class="<?= $isActive('/returns') ?>"><?= Icon::svg('undo') ?> <?= t('nav.returns') ?></a>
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
            <form method="post" action="/logout" class="logout-form">
                <?= Csrf::field() ?>
                <button type="submit" class="logout-link"><?= Icon::svg('logout') ?> <?= t('nav.logout') ?></button>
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
        <?php if (!empty($_SESSION['flash_success'])): ?>
            <div class="alert alert-success" role="status"><?= Icon::svg('check') ?> <?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger" role="alert"><?= Icon::svg('alert') ?> <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>
        <?= $content ?>
    </main>
</div>
<script>
(function () {
    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');
    if (!toggle || !sidebar) { return; }
    // Состояние меню — в одном месте: класс open (CSS) и aria-expanded у кнопки (скринридер) не расходятся.
    function setOpen(open) {
        sidebar.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    toggle.addEventListener('click', function () {
        setOpen(!sidebar.classList.contains('open'));
    });
    document.addEventListener('click', function (e) {
        if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== toggle && !toggle.contains(e.target)) {
            setOpen(false);
        }
    });
    // Escape закрывает меню; если фокус был внутри него — возвращаем на кнопку «☰», иначе он пропал бы вместе с закрытым меню.
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('open')) {
            var focusInside = sidebar.contains(document.activeElement);
            setOpen(false);
            if (focusInside) { toggle.focus(); }
        }
    });
})();
</script>
<script>
// Таблицы класса stack-sm рисуются карточками (CSS в app.css), если не помещаются в свою обёртку. Подпись каждой ячейки берём
// из заголовка её столбца, чтобы она совпадала с шапкой и переводилась вместе с ней. Роли возвращают таблице смысл для скринридеров:
// при display:block браузеры иначе перестают считать её таблицей.
(function () {
    var tables = document.querySelectorAll('table.stack-sm');
    // Подписи ячеек и роли. Вызывается и для строк, которые страница рисует позже сама (корзина продажи), — см. MutationObserver ниже.
    function labelTable(table) {
        var labels = [], heads = table.querySelectorAll('thead th');
        for (var h = 0; h < heads.length; h++) { labels.push((heads[h].textContent || '').replace(/\s+/g, ' ').trim()); }
        table.setAttribute('role', 'table');
        var parts = table.querySelectorAll('thead, tbody');
        for (var p = 0; p < parts.length; p++) { parts[p].setAttribute('role', 'rowgroup'); }
        var rows = table.querySelectorAll('tr');
        for (var r = 0; r < rows.length; r++) {
            rows[r].setAttribute('role', 'row');
            var cells = rows[r].children;
            for (var c = 0; c < cells.length; c++) {
                var isHead = cells[c].tagName === 'TH';
                cells[c].setAttribute('role', isHead ? 'columnheader' : 'cell');
                if (!isHead && labels[c]) { cells[c].setAttribute('data-label', labels[c]); }
            }
        }
    }
    for (var t = 0; t < tables.length; t++) { labelTable(tables[t]); }
    // Карточки нужны, если таблица шире отведённого ей места ИЛИ места слишком мало для читаемой таблицы (телефон в портрете):
    // меряем в «табличном» виде и ставим/снимаем is-stacked.
    // Доступная ширина — без внутренних отступов обёртки (таблица лежит и прямо в .card, где padding не в счёт).
    function avail(el) {
        var cs = getComputedStyle(el);
        return el.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0);
    }
    var MIN_TABLE_WIDTH = 480;   // уже этого места таблица даже «влезая» нечитаема: «R-/2400», дата в три строки, сумма по слогам
    function fit() {
        for (var i = 0; i < tables.length; i++) {
            var tb = tables[i], wrap = tb.parentElement;
            tb.classList.remove('is-stacked');
            if (!wrap || !wrap.clientWidth) { continue; }          // скрыта (закрытая вкладка/details): ширина неизвестна — решим, когда станет видимой
            if (tb.offsetWidth > avail(wrap) + 1 || avail(wrap) < MIN_TABLE_WIDTH) { tb.classList.add('is-stacked'); }
        }
    }
    if (!tables.length) { return; }
    fit();
    // Строки, которые страница дорисовывает сама (корзина продажи: renderCart() пересоздаёт содержимое <tbody>), тоже должны получить
    // подписи и пересчёт режима. Следим за составом строк; сами меняем только атрибуты и класс таблицы, не строки, — цикла нет.
    if (window.MutationObserver) {
        for (var m = 0; m < tables.length; m++) {
            (function (table) {
                for (var b = 0; b < table.tBodies.length; b++) {
                    new MutationObserver(function () { labelTable(table); fit(); }).observe(table.tBodies[b], { childList: true });
                }
            })(tables[m]);
        }
    }
    window.addEventListener('load', fit);                                  // после загрузки картинок и шрифтов ширина колонок меняется
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fit); }
    document.addEventListener('toggle', fit, true);                        // таблица в закрытом <details>: ширина 0 до раскрытия
    if (window.ResizeObserver) {
        // Следим за шириной обёртки: ловит и поворот экрана, и показ скрытой вкладки (настройки → «Сотрудники»: у скрытой
        // панели ширина 0, при переключении она становится видимой). Только изменение ШИРИНЫ — иначе переход в карточки,
        // меняющий высоту, запускал бы пересчёт по кругу.
        var ro = new ResizeObserver(function (entries) {
            for (var i = 0; i < entries.length; i++) {
                var w = Math.round(entries[i].contentRect.width);
                if (entries[i].target._fitW === w) { continue; }
                entries[i].target._fitW = w;
                fit();
            }
        });
        for (var o = 0; o < tables.length; o++) { if (tables[o].parentElement) { ro.observe(tables[o].parentElement); } }
    } else {
        var timer;
        window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(fit, 100); });
    }
})();
</script>
<script>
// Защита от двойного нажатия: повторный клик по «Принять», «Оформить продажу», «Вернуть» не отправит форму
// второй раз. (Сервер тоже защищён блокировкой строки — это вторая линия.)
(function () {
    var RESET_MS = 12000;
    function release(form) {
        form.dataset.submitting = '';
        var btns = form.querySelectorAll('button[disabled], input[type=submit][disabled]');
        for (var i = 0; i < btns.length; i++) { btns[i].disabled = false; btns[i].removeAttribute('aria-busy'); }
    }
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM' || (form.method || '').toLowerCase() !== 'post') { return; }
        if (e.defaultPrevented) { return; }          // страница сама остановила отправку (проверка полей)
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        form.dataset.submitting = '1';
        var btns = form.querySelectorAll('button[type=submit], input[type=submit], button:not([type])');
        for (var i = 0; i < btns.length; i++) { btns[i].disabled = true; btns[i].setAttribute('aria-busy', 'true'); }
        setTimeout(function () { release(form); }, RESET_MS);   // если страница осталась (нет сети) — снова разрешаем
    });
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) { return; }               // вернулись кнопкой «Назад»
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) { release(forms[i]); }
    });
})();
</script>
<script>
// Тексты оверлея веб-камеры (assets/js/webcam-capture.js — статический файл, переводов сам не знает).
window.CAMERA_MSG = {
    dialog: <?= json_encode(t('common.take_photo')) ?>,
    capture: <?= json_encode(t('camera.capture')) ?>,
    cancel: <?= json_encode(t('common.cancel')) ?>,
    unavailable: <?= json_encode(t('camera.unavailable')) ?>,
    denied: <?= json_encode(t('camera.denied')) ?>
};
</script>
<script src="/assets/js/dialog.js"></script>
</body>
</html>
