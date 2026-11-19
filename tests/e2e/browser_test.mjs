// Браузерный прогон основных сценариев ShopBase (этап 6) — то, что smoke.sh (curl) проверить не может: JavaScript.
//
//   cd tests/e2e && npm install        (один раз; ставится только playwright-core, браузеры НЕ скачиваются)
//   node tests/e2e/browser_test.mjs [адрес]     по умолчанию http://localhost:8080 (Docker с демо-данными)
//
// Использует установленный Microsoft Edge (или Chrome: QARZ_E2E_CHANNEL=chrome). Только читает и щёлкает:
// продажа не проводится, база не меняется — убирать за прогоном нечего.
// Проверяет: вход (название магазина в заголовке и шапке, свой favicon), что на основных страницах нет ошибок JS
// и нарушений CSP, глобальный поиск Ctrl+K, корзину POS (поиск товара → строка в корзине → итог), переключение
// периода на графике «Доходов», вкладки настроек, мобильное меню и выход.
import { chromium } from 'playwright-core';

const BASE = process.argv[2] || process.env.QARZ_E2E_BASE || 'http://localhost:8080';
const LOGIN = process.env.QARZ_SMOKE_USER || 'nishonova';
const PASS = process.env.QARZ_SMOKE_PASS || '543210';
const CHANNEL = process.env.QARZ_E2E_CHANNEL || 'msedge';
// Поиск ищет от 2 букв; «пл» есть в демо-товарах («платье»). На другой базе задайте QARZ_E2E_QUERY.
const QUERY = process.env.QARZ_E2E_QUERY || 'пл';

let passed = 0;
let failed = 0;
const ok = (title, cond, details = '') => {
  if (cond) { passed++; console.log(`  [OK]  ${title}`); } else { failed++; console.log(`  [FAIL] ${title} ${details}`); }
};

const browser = await chromium.launch({ channel: CHANNEL, headless: true });
const context = await browser.newContext({ viewport: { width: 1366, height: 840 }, locale: 'ru-RU' });
const page = await context.newPage();
const jsErrors = [];
page.on('pageerror', (e) => jsErrors.push(`${page.url()}: ${e.message}`));
page.on('console', (m) => {
  if (m.type() === 'error') jsErrors.push(`${page.url()}: ${m.text()}`);
});

try {
  console.log('== Вход');
  await page.goto(`${BASE}/login`);
  const loginTitle = await page.title();
  const shop = (await page.locator('.login-brand .brand-name').textContent())?.trim() || '';
  ok(`название магазина на странице входа: «${shop}»`, shop !== '' && loginTitle.endsWith(shop), loginTitle);
  await page.fill('#username', LOGIN);
  await page.fill('#password', PASS);
  await Promise.all([page.waitForURL(/\/dashboard/), page.click('form[action="/login"] button[type=submit]')]);
  ok('вход владельца → главная', page.url().includes('/dashboard'));
  ok('шапка: название магазина', ((await page.locator('.sidebar .brand-name').textContent()) || '').trim() === shop);
  const icon = await page.locator('link[rel=icon]').getAttribute('href');
  const iconResp = await page.request.get(BASE + icon);
  ok(`favicon магазина отдаётся (${icon})`, iconResp.ok() && /^image\//.test(iconResp.headers()['content-type'] || ''));

  console.log('== Страницы без ошибок JavaScript и CSP');
  for (const p of ['/dashboard', '/dashboard/overview', '/clients', '/clients/1', '/products', '/sales', '/sales/create',
                   '/debts', '/cash', '/reports', '/returns', '/settings', '/sales/1/receipt']) {
    const before = jsErrors.length;
    const resp = await page.goto(BASE + p);
    await page.waitForLoadState('networkidle');
    ok(`${p}: ${resp?.status()}, без ошибок в консоли`, resp?.status() === 200 && jsErrors.length === before, jsErrors.slice(before).join(' | '));
  }

  console.log('== Глобальный поиск (Ctrl+K)');
  await page.goto(`${BASE}/dashboard`);
  await page.waitForLoadState('networkidle');
  await page.keyboard.press('Control+K');
  await page.locator('#spInput').waitFor({ state: 'visible' });
  await page.fill('#spInput', QUERY);
  const spItem = await page.locator('#spResults .sp-item').first().waitFor({ state: 'visible', timeout: 8000 })
    .then(() => true).catch(() => false);
  ok('Ctrl+K открывает поиск и показывает результаты', spItem, await page.locator('#spResults').innerText().catch(() => ''));
  await page.keyboard.press('Escape');

  console.log('== Касса: товар в корзину (без проведения продажи)');
  await page.goto(`${BASE}/sales/create`);
  await page.fill('#productSearch', QUERY);
  const first = page.locator('#productResults .item:not(.muted)').first();
  await first.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
  if (await first.count()) {
    await first.click();
    await page.waitForFunction(() => !document.getElementById('cartEmptyRow') || document.getElementById('cartEmptyRow').offsetParent === null
      || document.querySelectorAll('#cartBody tr').length > 1, null, { timeout: 5000 }).catch(() => {});
    const total = ((await page.locator('#totalPreview').textContent()) || '').replace(/\D/g, '');
    ok(`товар добавлен, итог посчитан: ${total}`, Number(total) > 0);
  } else {
    ok('поиск товара в кассе показывает результаты', false);
  }

  console.log('== «Доходы»: переключение периода графика');
  await page.goto(`${BASE}/dashboard/overview`);
  const chartResp = page.waitForResponse((r) => r.url().includes('/dashboard/chart-data?period=year'));
  await page.click('button[data-period=year]');
  const cr = await chartResp;
  const data = await cr.json();
  ok('период «год»: данные графика пришли', cr.ok() && data && typeof data === 'object');

  console.log('== Настройки: вкладки');
  await page.goto(`${BASE}/settings`);
  await page.click('a[data-tab=shop]');
  ok('вкладка «Магазин» открывается, есть загрузка логотипа', await page.locator('#shop_logo').isVisible());
  await page.click('a[data-tab=system]');
  ok('вкладка «Система» открывается', await page.locator('[data-tab-panel=system]').isVisible());

  console.log('== Телефон: меню и выход');
  await page.setViewportSize({ width: 390, height: 800 });
  await page.goto(`${BASE}/dashboard`);
  await page.click('#menuToggle');
  ok('мобильное меню открывается', (await page.locator('#menuToggle').getAttribute('aria-expanded')) === 'true');
  await Promise.all([page.waitForURL(/\/login/), page.click('.logout-link')]);
  ok('выход → страница входа', page.url().includes('/login'));
  ok('за прогон ни одной ошибки JavaScript', jsErrors.length === 0, jsErrors.join(' | '));
} catch (e) {
  ok('прогон без исключений', false, String(e));
} finally {
  await browser.close();
}

console.log(`\nПройдено: ${passed}, упало: ${failed}`);
process.exit(failed ? 1 : 0);
