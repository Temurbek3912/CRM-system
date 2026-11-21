// Браузерный прогон основных сценариев ShopBase (этап 6) — то, что smoke.sh (curl) проверить не может: JavaScript.
//
//   cd tests/e2e && npm install        (один раз; ставится только playwright-core, браузеры НЕ скачиваются)
//   node tests/e2e/browser_test.mjs [адрес]     по умолчанию http://localhost:8080 (Docker с демо-данными)
//
// Использует установленный Microsoft Edge (или Chrome: QARZ_E2E_CHANNEL=chrome). Только читает и щёлкает:
// тестовые продажи и права убираются в конце прогона (см. ниже).
// Проверяет: вход (название магазина в заголовке и шапке, свой favicon), что на основных страницах нет ошибок JS
// и нарушений CSP, глобальный поиск Ctrl+K, корзину POS (поиск товара → строка в корзине → итог), переключение
// периода на графике «Доходов», вкладки настроек, мобильное меню и выход.
// Этап 7.1: браузер «в тёмной теме Windows» (colorScheme: 'dark') — программа всё равно светлая; «луна» в меню
// включает тёмную, она держится после перезагрузки, чек остаётся светлым; в конце тема возвращается на светлую.
// /dev/ui (образец компонентов, только в режиме разработки): обе темы, степпер, фильтр, панель справа и Esc.
// Этап 7.2: меню из 8 разделов — каждый открывается за один клик, вкладки раздела, старые адреса ведут в новые места,
// F2 — «Продать», меню пользователя; на телефоне — нижняя панель из 5 кнопок и «Ещё» со всеми разделами.
// Этап 7.8: владелец выдаёт кассиру «Возвраты» на экране «Сотрудники» → кассир (уже в программе) делает возврат;
// владелец сбрасывает права к набору → у кассира нет кнопки, адрес — 403. Для этого создаётся одна тестовая продажа,
// в конце она убирается tests/purge_test_traces.php (вместе с возвратом), записи журнала о правах — тоже.
// Этап 7.4 «Продать»: через экран проводятся 4 продажи — наличные и карта без клиента (чек без имени, в «Чеках» —
// «Без клиента»), рассрочка с клиентом из окна выбора (без клиента «Оформить» не уходит) и смешанная; убираются в конце.
import { chromium } from 'playwright-core';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const BASE = process.argv[2] || process.env.QARZ_E2E_BASE || 'http://localhost:8080';
const LOGIN = process.env.QARZ_SMOKE_USER || 'nishonova';
const PASS = process.env.QARZ_SMOKE_PASS || '543210';
const CHANNEL = process.env.QARZ_E2E_CHANNEL || 'msedge';
// Поиск ищет от 2 букв; «пл» есть в демо-товарах («платье»). На другой базе задайте QARZ_E2E_QUERY.
const QUERY = process.env.QARZ_E2E_QUERY || 'пл';
const CASH_LOGIN = process.env.QARZ_SMOKE_CASHIER || 'sardor';
const CASH_PASS = process.env.QARZ_SMOKE_CASHIER_PASS || 'demo1234';
const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
// SQL и уборка — через Docker (как в smoke.sh).
const sql = (q) => execFileSync('docker', ['compose', 'exec', '-T', 'db', 'mariadb', '-uqarz', '-pqarz', 'qarz_pro', '-N', '-e', q],
  { cwd: ROOT, encoding: 'utf8' }).trim();
let testSaleId = null;
const uiSales = [];   // продажи этапа 7.4 через экран «Продать» — убираются в конце
let logFrom = null;

let passed = 0;
let failed = 0;
const ok = (title, cond, details = '') => {
  if (cond) { passed++; console.log(`  [OK]  ${title}`); } else { failed++; console.log(`  [FAIL] ${title} ${details}`); }
};

const browser = await chromium.launch({ channel: CHANNEL, headless: true });
const context = await browser.newContext({ viewport: { width: 1366, height: 840 }, locale: 'ru-RU', colorScheme: 'dark' });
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
  ok('меню: название магазина', ((await page.locator('.sidebar .brand-name').textContent()) || '').trim() === shop);
  const icon = await page.locator('link[rel=icon]').getAttribute('href');
  const iconResp = await page.request.get(BASE + icon);
  ok(`favicon магазина отдаётся (${icon})`, iconResp.ok() && /^image\//.test(iconResp.headers()['content-type'] || ''));

  console.log('== Главная и режим скрытности (7.3): всегда скрыта после входа, F8, вкладки, автоскрытие');
  const amounts = (p = page) => p.evaluate(() => document.body.getAttribute('data-amounts'));
  const f8 = async (p = page) => { await Promise.all([p.waitForEvent('load'), p.keyboard.press('F8')]); await p.waitForLoadState('networkidle'); };
  await page.goto(`${BASE}/dashboard`);
  ok('после входа главная скрыта: «Суммы и долги скрыты», должников нет, суммы «• • •»', (await amounts()) === 'hidden'
    && await page.locator('main .ui-veil').isVisible() && (await page.locator('.home-row').count()) === 0
    && (await page.locator('.ui-kpi .ui-mask').count()) >= 3);
  ok('рабочие кнопки на месте: «Продать» и ещё 4 плитки', (await page.locator('.home-acts .ui-act').count()) === 5);
  await f8();
  ok('F8 → суммы показаны, «Кто должен заплатить» со строками', (await amounts()) === 'shown'
    && (await page.locator('.home-due .home-row').count()) > 0 && (await page.locator('.ui-kpi .ui-mask').count()) === 0);
  await page.click('#dueTab-week');
  ok('вкладка «На неделе» переключает список', await page.locator('#duePanel-week').isVisible() && !(await page.locator('#duePanel-late').isVisible())
    && (await page.locator('#dueTab-week').getAttribute('aria-selected')) === 'true');
  await page.reload();
  ok('перезагрузка не меняет состояние (оно в сеансе)', (await amounts()) === 'shown');
  const tab2 = await context.newPage();
  await tab2.goto(`${BASE}/clients/debts`);
  ok('другая вкладка: «Долги» тоже показаны', (await amounts(tab2)) === 'shown' && (await tab2.locator('main .ui-veil').count()) === 0);
  await Promise.all([page.waitForEvent('load'), page.click('.shell-top [data-privacy-toggle]')]);
  ok('кнопка-глаз «Скрыть» в шапке → снова скрыто', (await amounts()) === 'hidden' && await page.locator('main .ui-veil').isVisible());
  await tab2.reload();
  ok('другая вкладка после перезагрузки тоже скрыта', (await amounts(tab2)) === 'hidden' && await tab2.locator('main .ui-veil').isVisible());
  await tab2.close();
  // Автоскрытие: часы новой вкладки ускоряем — 2 минуты без мыши и клавиатуры (по умолчанию) → суммы прячутся сами.
  await f8();
  const idle = await context.newPage();
  await idle.clock.install();
  await idle.goto(`${BASE}/dashboard`);
  ok('перед простоем суммы показаны', (await amounts(idle)) === 'shown');
  const reloaded = idle.waitForEvent('load', { timeout: 15000 }).then(() => true).catch(() => false);
  await idle.clock.fastForward('02:10');
  const autoHidden = await reloaded;
  await idle.waitForLoadState('networkidle').catch(() => {});
  ok('2 минуты простоя → страница спрятала суммы сама', autoHidden && (await amounts(idle)) === 'hidden' && (await idle.locator('main .ui-veil').count()) === 1);
  await idle.close();
  await page.reload();
  ok('после автоскрытия главная скрыта и в основной вкладке', (await amounts()) === 'hidden');
  await f8();   // дальше — страницы с суммами (график «Доходов» и др.)

  console.log('== Страницы без ошибок JavaScript и CSP');
  for (const p of ['/dashboard', '/reports/income', '/clients', '/clients/1', '/products', '/products/categories', '/reports/sales',
                   '/sales/create', '/clients/debts', '/barcodes', '/cash', '/reports', '/reports/returns', '/settings', '/sales/1/receipt']) {
    const before = jsErrors.length;
    const resp = await page.goto(BASE + p);
    await page.waitForLoadState('networkidle');
    ok(`${p}: ${resp?.status()}, без ошибок в консоли`, resp?.status() === 200 && jsErrors.length === before, jsErrors.slice(before).join(' | '));
  }

  console.log('== Меню из 8 разделов (7.2): каждый раздел за один клик');
  const SECTIONS = [['home', /\/dashboard$/], ['sell', /\/sales\/create$/], ['clients', /\/clients$/], ['goods', /\/products$/],
    ['codes', /\/barcodes$/], ['cash', /\/cash$/], ['reports', /\/reports\/income$/], ['settings', /\/settings$/]];
  await page.goto(`${BASE}/dashboard`);
  ok('в меню ровно 8 разделов', (await page.locator('.sidebar .snav').count()) === 8);
  for (const [key, re] of SECTIONS) {
    await Promise.all([page.waitForURL(re), page.click(`.sidebar .snav--${key}`)]);
    ok(`«${key}» → ${new URL(page.url()).pathname}, пункт подсвечен`,
      re.test(new URL(page.url()).pathname) && (await page.locator(`.sidebar .snav--${key}`).getAttribute('aria-current')) === 'page');
  }
  await page.goto(`${BASE}/reports/sales`);
  ok('вкладки «Отчётов»: Деньги, Чеки, Возвраты, Товары и клиенты; «Чеки» выбраны',
    (await page.locator('.ui-tabs a').count()) === 4 && (await page.locator('.ui-tabs a[aria-current=page]').getAttribute('href')) === '/reports/sales');
  await Promise.all([page.waitForURL(/\/reports\/returns$/), page.click('.ui-tabs a[href="/reports/returns"]')]);
  ok('вкладка «Возвраты» открывается', (await page.locator('.ui-tabs a[aria-current=page]').getAttribute('href')) === '/reports/returns');
  for (const [from, to] of [['/debts?status=overdue', '/clients/debts?status=overdue'], ['/dashboard/overview', '/reports/income'],
                            ['/sales', '/reports/sales'], ['/returns', '/reports/returns'], ['/categories', '/products/categories']]) {
    await page.goto(BASE + from);
    const u = new URL(page.url());
    ok(`старый адрес ${from} → ${to}`, u.pathname + u.search === to, u.pathname + u.search);
  }
  await page.goto(`${BASE}/clients`);
  await page.waitForLoadState('networkidle');
  await Promise.all([page.waitForURL(/\/sales\/create$/), page.keyboard.press('F2')]);
  ok('F2 → «Продать»', page.url().endsWith('/sales/create'));
  await page.goto(`${BASE}/dashboard`);
  await page.click('.shell-user > summary');
  ok('меню пользователя открывается: профиль, язык, сменить пользователя, выйти',
    await page.locator('.shell-user .ui-drop__menu a[href="/settings"]').first().isVisible()
    && (await page.locator('.shell-user__lang button').count()) === 2 && await page.locator('.shell-user .logout-link').isVisible());
  await page.keyboard.press('Escape');
  ok('Esc закрывает меню пользователя', !(await page.locator('.shell-user').evaluate((d) => d.open)));
  ok('чип смены ведёт в «Кассу»', (await page.locator('.shell-shift').getAttribute('href')) === '/cash');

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

  console.log('== «Продать» (7.4): нал и карта без клиента, рассрочка с клиентом из окна, смешанная');
  {
    const codeA = sql('SELECT barcode FROM products WHERE id = 4');
    const codeB = sql('SELECT barcode FROM products WHERE id = 1');
    const clientName = sql('SELECT full_name FROM clients WHERE id = 1');
    const saleIdFrom = (url) => (url.match(/sales\/(\d+)\/receipt/) || [])[1] || null;
    // waitForFunction здесь не годится: строгий CSP (без eval) его блокирует — опрашиваем сами.
    const pieces = () => page.evaluate(() => Array.from(document.querySelectorAll('#cartBody .qtyInput')).reduce((s, i) => s + Number(i.value), 0));
    const scan = async (code) => {
      const before = await pieces();
      await page.fill('#productSearch', code);
      await page.press('#productSearch', 'Enter');
      for (let t = 0; t < 50 && (await pieces()) <= before; t++) { await page.waitForTimeout(100); }
    };
    const submit = async () => {
      await Promise.all([page.waitForURL(/\/sales\/\d+\/receipt/, { timeout: 10000 }), page.keyboard.press('F9')]);
      const id = saleIdFrom(page.url());
      if (id) { uiSales.push(id); }
      return id;
    };
    const receiptText = async () => (await page.locator('body').innerText()).replace(/\s+/g, ' ');

    // Наличные без клиента: «Без клиента» по умолчанию, быстрая сумма «Покупатель дал» и сдача.
    await page.goto(`${BASE}/sales/create`);
    ok('продажа открывается «Без клиента», «Наличные» нажата', (await page.locator('#clientBox .sell-client--none').count()) === 1
      && (await page.locator('.sell-pay3 [data-pay=cash]').getAttribute('aria-pressed')) === 'true' && (await page.inputValue('#clientIdInput')) === '');
    await scan(codeA);
    await scan(codeA);
    ok('скан дважды — одна строка, 2 шт.', (await page.locator('#cartBody .qtyInput').count()) === 1 && (await page.inputValue('#cartBody .qtyInput')) === '2');
    const quick = page.locator('#givenQuick button');
    ok('«Покупатель дал»: 4 быстрые суммы', (await quick.count()) === 4);
    await quick.nth(1).click();
    const total = Number(((await page.textContent('#totalPreview')) || '').replace(/\D/g, ''));
    const given = Number(((await quick.nth(1).getAttribute('data-given')) || '0'));
    const change = Number(((await page.textContent('#changePreview')) || '').replace(/\D/g, ''));
    ok(`сдача: ${given} − ${total} = ${change}`, given > total && change === given - total && await page.locator('#changeBox').isVisible());
    const cashId = await submit();
    let rt = await receiptText();
    ok(`наличные без клиента → чек №${cashId} без имени, «Наличными»`, !!cashId && !rt.includes('Клиент:') && rt.includes('Наличными'));

    // Карта без клиента: «Покупатель дал» не нужен.
    await page.goto(`${BASE}/sales/create`);
    await scan(codeB);
    await page.click('.sell-pay3 [data-pay=card]');
    ok('«Карта»: «Покупатель дал» спрятан, окно клиента не открылось', !(await page.locator('#givenBox').isVisible())
      && !(await page.locator('#clientModal').isVisible()));
    const cardId = await submit();
    rt = await receiptText();
    ok(`карта без клиента → чек №${cardId} без имени, «Картой»`, !!cardId && !rt.includes('Клиент:') && rt.includes('Картой')
      && sql(`SELECT CONCAT(IFNULL(client_id,'null'),'|',sale_type,'|',cash_payment_method) FROM sales WHERE id = ${cardId}`) === 'null|cash|card');

    // Рассрочка без клиента: сразу окно выбора; закрыли — F9 не оформляет, а снова просит клиента.
    await page.goto(`${BASE}/sales/create`);
    await scan(codeB);
    await page.click('.sell-pay3 [data-pay=credit]');
    await page.locator('#clientModal').waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
    ok('«Рассрочка» без клиента → окно «Кто покупает в рассрочку?»', await page.locator('#clientModal').isVisible());
    await page.keyboard.press('Escape');
    await page.locator('#clientModal').waitFor({ state: 'hidden', timeout: 3000 }).catch(() => {});
    ok('без клиента — жёлтая подсказка «выберите клиента»', (await page.locator('#clientBox .sell-client--need').count()) === 1);
    await page.click('#saleSubmit');
    await page.locator('#clientModal').waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
    ok('«Оформить» без клиента не уходит, а открывает окно клиента', page.url().endsWith('/sales/create') && await page.locator('#clientModal').isVisible());
    await page.fill('#clientSearch', clientName.split(' ')[0]);
    const citem = page.locator('#clientResults .sell-citem', { hasText: clientName }).first();
    await citem.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
    ok('в окне у клиента видны долг/надёжность', (await citem.locator('.ui-chip').count()) > 0);
    await citem.click();
    ok('клиент выбран, окно закрыто', (await page.inputValue('#clientIdInput')) === '1' && !(await page.locator('#clientModal').isVisible()));
    await page.click('.sell-terms [data-months="6"]');
    ok('срок 6 мес., «Каждый месяц» посчитан', (await page.inputValue('#months')) === '6' && /\d/.test((await page.textContent('#monthlyPreview')) || ''));
    const creditId = await submit();
    rt = await receiptText();
    ok(`рассрочка → чек №${creditId} с клиентом, 6 мес.`, !!creditId && rt.includes(clientName) && /6 мес/.test(rt)
      && sql(`SELECT CONCAT(client_id,'|',sale_type) FROM sales WHERE id = ${creditId}`) === '1|installment');

    // Смешанная: два товара, у одного сняли «В долг»; взнос — картой.
    await page.goto(`${BASE}/sales/create?client=1`);
    ok('/sales/create?client=1 — клиент уже выбран', (await page.inputValue('#clientIdInput')) === '1');
    await scan(codeA);
    await scan(codeB);
    await page.click('.sell-pay3 [data-pay=credit]');
    ok('«Рассрочка» с выбранным клиентом — окно не открывается, колонка «В долг» видна',
      !(await page.locator('#clientModal').isVisible()) && await page.locator('#cartBody .creditCheck').first().isVisible());
    await page.locator('#cartBody .creditCheck').nth(1).uncheck();
    await page.fill('#down_payment', '10000');
    await page.click('.sell-seg2 [data-now=card]');
    ok('«Сейчас» и «В долг» посчитаны', await page.locator('#splitPreview').isVisible() && (await page.inputValue('#cashMethodInput')) === 'card');
    const mixedId = await submit();
    ok(`смешанная → чек №${mixedId}: mixed, картой`, !!mixedId
      && sql(`SELECT CONCAT(sale_type,'|',cash_payment_method) FROM sales WHERE id = ${mixedId}`) === 'mixed|card');

    // В отчёте «Чеки» продажа без клиента — «Без клиента».
    await page.goto(`${BASE}/reports/sales`);
    if ((await amounts()) === 'hidden') { await f8(); }
    const row = page.locator('tr', { hasText: `MM-${String(cashId).padStart(5, '0')}` }).first();
    ok('в «Чеках» продажа без клиента — «Без клиента»', ((await row.innerText().catch(() => '')) || '').includes('Без клиента'));
    // Суммы оставляем показанными, как до блока: дальше «Доходы» ждут график.

    // Телефон: экран «Продать» не шире 375 px.
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto(`${BASE}/sales/create`);
    await scan(codeA);
    ok('телефон: «Продать» с товаром не шире экрана', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
    await page.setViewportSize({ width: 1366, height: 840 });
  }

  console.log('== «Доходы»: переключение периода графика');
  await page.goto(`${BASE}/reports/income`);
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

  console.log('== Тема: светлая по умолчанию, «луна» в шапке, печать светлая (7.1, 7.2)');
  const bodyBg = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
  const isLight = (rgb) => { const n = (rgb.match(/\d+/g) || []).map(Number); return n.length >= 3 && (n[0] + n[1] + n[2]) / 3 > 200; };
  const htmlTheme = () => page.evaluate(() => document.documentElement.getAttribute('data-theme'));
  // Кнопка темы отправляет форму и возвращает на ту же страницу — ждём саму перезагрузку, а не адрес.
  const setTheme = async (t) => {
    await Promise.all([page.waitForEvent('load'), page.click(`.shell-top .ui-mode button[value=${t}]`)]);
    await page.waitForLoadState('networkidle');
  };
  await page.goto(`${BASE}/dashboard`);
  ok('Windows в тёмной теме, а у пользователя светлая: нет data-theme, фон светлый', (await htmlTheme()) === null && isLight(await bodyBg()), await bodyBg());
  await setTheme('dark');
  ok('«луна» → data-theme="dark", фон тёмный', (await htmlTheme()) === 'dark' && !isLight(await bodyBg()), await bodyBg());
  await page.reload();
  ok('тёмная тема держится после перезагрузки', (await htmlTheme()) === 'dark'
    && (await page.locator('.ui-mode button[value=dark]').getAttribute('aria-pressed')) === 'true');
  await page.goto(`${BASE}/sales/1/receipt`);
  ok('чек в тёмной теме остаётся светлым', (await htmlTheme()) === null && isLight(await bodyBg()), await bodyBg());

  console.log('== /dev/ui: образец компонентов');
  const devBefore = jsErrors.length;
  const devResp = await page.goto(`${BASE}/dev/ui`);
  await page.waitForLoadState('networkidle');
  if (devResp?.status() === 404) {
    ok('/dev/ui — 404 (режим разработки выключен), проверка пропущена', true);
  } else {
    ok('/dev/ui: 200, обе темы на странице', devResp?.status() === 200
      && (await page.locator('[data-sheet=light]').count()) === 1 && (await page.locator('[data-sheet=dark]').count()) === 1);
    const sheetBg = (t) => page.locator(`[data-sheet=${t}]`).evaluate((el) => getComputedStyle(el).backgroundColor);
    ok('светлый лист светлый, тёмный — тёмный', isLight(await sheetBg('light')) && !isLight(await sheetBg('dark')));
    const step = page.locator('[data-sheet=light] [data-ui-step]').first();
    const qty = step.locator('input');
    const q0 = Number(await qty.inputValue());
    await step.locator('button[data-step="1"]').click();
    await step.locator('button[data-step="1"]').click();
    await step.locator('button[data-step="-1"]').click();
    ok(`степпер: ${q0} → +1 +1 −1 = ${q0 + 1}`, Number(await qty.inputValue()) === q0 + 1);
    await qty.fill('0');
    await qty.dispatchEvent('input');
    ok('степпер: на минимуме «−» выключена', await step.locator('button[data-step="-1"]').isDisabled());
    const drop = page.locator('[data-sheet=light] details.ui-drop').first();
    await drop.locator('summary').click();
    ok('выпадающий фильтр открывается', await drop.evaluate((d) => d.open));
    await page.keyboard.press('Escape');
    ok('Esc закрывает фильтр', !(await drop.evaluate((d) => d.open)));
    await drop.locator('summary').click();
    await page.locator('[data-sheet=light] h2').first().click();
    ok('щелчок вне фильтра закрывает его', !(await drop.evaluate((d) => d.open)));
    const opener = page.locator('[data-sheet=light] [data-drawer-open]').first();
    const drawer = page.locator('#' + (await opener.getAttribute('data-drawer-open')));
    await opener.click();
    ok('панель справа открывается', await drawer.isVisible() && (await opener.getAttribute('aria-expanded')) === 'true');
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden', timeout: 3000 }).catch(() => {});
    ok('Esc закрывает панель справа', !(await drawer.isVisible()) && (await opener.getAttribute('aria-expanded')) === 'false');
    ok('/dev/ui без ошибок JavaScript', jsErrors.length === devBefore, jsErrors.slice(devBefore).join(' | '));
  }

  console.log('== Тема: обратно светлая');
  await page.goto(`${BASE}/dashboard`);
  await setTheme('light');
  ok('«солнце» → снова светлая (демо-база без следов)', (await htmlTheme()) === null && isLight(await bodyBg()));

  console.log('== Права: владелец выдал кассиру «Возвраты» → кассир делает возврат; отозвал → нет кнопки, 403 (этап 7.8)');
  logFrom = sql('SELECT COALESCE(MAX(id), 0) FROM activity_log');
  const cashId = sql(`SELECT id FROM users WHERE username = '${CASH_LOGIN}'`);
  // Тестовая продажа в долг от владельца (как в smoke.sh) — её и вернёт кассир.
  await page.goto(`${BASE}/sales/create`);
  const csrf = await page.locator('input[name=_csrf]').first().getAttribute('value');
  const price = sql('SELECT sale_price FROM products WHERE id = 1');
  const sold = await page.request.post(`${BASE}/sales`, { maxRedirects: 0, form: { _csrf: csrf, client_id: '1', months: '3', down_payment: '0',
    cart_json: JSON.stringify([{ product_id: 1, quantity: 1, unit_price: price, payment_method: 'installment' }]) } });
  testSaleId = ((sold.headers().location || '').match(/sales\/(\d+)/) || [])[1] || null;
  ok(`тестовая продажа №${testSaleId}`, !!testSaleId, sold.headers().location || sold.status());

  const cashCtx = await browser.newContext({ viewport: { width: 1366, height: 840 }, locale: 'ru-RU' });
  const cash = await cashCtx.newPage();
  cash.on('pageerror', (e) => jsErrors.push(`кассир ${cash.url()}: ${e.message}`));
  await cash.goto(`${BASE}/login`);
  await cash.fill('#username', CASH_LOGIN);
  await cash.fill('#password', CASH_PASS);
  await Promise.all([cash.waitForURL(/\/dashboard/), cash.click('form[action="/login"] button[type=submit]')]);
  await cash.goto(`${BASE}/sales/${testSaleId}/receipt`);
  ok('до выдачи: у кассира на чеке нет «Возврат»', (await cash.locator(`a[href="/sales/${testSaleId}/return"]`).count()) === 0);

  await page.goto(`${BASE}/settings?tab=staff&user=${cashId}`);
  const form = page.locator('form[data-staff-perms]');
  ok('«Сотрудники»: форма «Что может …» видна', await form.isVisible());
  const sw = form.locator('label.ui-switch', { has: page.locator('input[value="returns.manage"]') });
  ok('«Возвраты» у кассира выключены', !(await sw.locator('input').isChecked()));
  await sw.click();
  ok('включили «Возвраты» → набор «Своё»', await form.locator('input[name=preset][value=custom]').isChecked()
    && (await form.locator('.staff-seg label.is-on').count()) === 1);
  await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]:not([name])').click()]);
  ok('права сохранены (сообщение и отметка «своё» в списке)', await page.locator('.alert-success').isVisible()
    && /своё/.test((await page.locator(`.staff-row[href*="user=${cashId}"] small`).textContent()) || ''));

  // Кассир не перезаходит: право действует со следующего запроса.
  await cash.reload();
  const retLink = cash.locator(`a[href="/sales/${testSaleId}/return"]`);
  ok('кассир (без повторного входа) видит «Возврат» на чеке', (await retLink.count()) === 1);
  await Promise.all([cash.waitForURL(/\/return$/), retLink.click()]);
  await cash.fill('#reason', 'e2e 7.8');
  await Promise.all([cash.waitForURL(/\/receipt/), cash.locator(`form[action="/sales/${testSaleId}/return"] button[type=submit]`).click()]);
  const returned = sql(`SELECT COUNT(*) FROM returns r JOIN sale_items si ON si.id = r.sale_item_id WHERE si.sale_id = ${testSaleId}`);
  ok('кассир оформил возврат', returned === '1', returned);

  await page.goto(`${BASE}/settings?tab=staff&user=${cashId}`);
  await Promise.all([page.waitForNavigation(), page.locator('form[data-staff-perms] [data-staff-reset]').click()]);
  ok('«Сбросить к набору» — отличий в базе нет', sql(`SELECT COUNT(*) FROM user_permissions WHERE user_id = ${cashId}`) === '0');
  await cash.reload();
  ok('отозвали — у кассира нет кнопки «Возврат»', (await cash.locator(`a[href="/sales/${testSaleId}/return"]`).count()) === 0);
  const forbidden = await cash.goto(`${BASE}/sales/${testSaleId}/return`);
  ok('отозвали — адрес возврата 403', forbidden?.status() === 403, forbidden?.status());
  await cashCtx.close();

  console.log('== Телефон (375 px): нижняя панель, «Ещё», выход');
  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto(`${BASE}/dashboard`);
  ok('страница не шире экрана телефона', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  if ((await amounts()) === 'hidden') { await Promise.all([page.waitForEvent('load'), page.click('.shell-top [data-privacy-toggle]')]); }
  ok('телефон: главная с суммами и должниками не шире экрана', (await amounts()) === 'shown'
    && await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  await Promise.all([page.waitForEvent('load'), page.click('.shell-top [data-privacy-toggle]')]);
  ok('телефон: кнопка-глаз прячет суммы', (await amounts()) === 'hidden');
  ok('боковое меню спрятано, внизу 5 кнопок', !(await page.locator('.sidebar').isVisible())
    && (await page.locator('.phone-bar .phone-bar__btn').count()) === 5 && await page.locator('.phone-bar').isVisible());
  await Promise.all([page.waitForURL(/\/sales\/create$/), page.click('.phone-bar__btn--sell')]);
  ok('«Продать» внизу → касса', page.url().endsWith('/sales/create'));
  await Promise.all([page.waitForURL(/\/clients$/), page.click('.phone-bar__btn--clients')]);
  ok('«Клиенты» внизу → клиенты', page.url().endsWith('/clients'));
  await page.click('#menuToggle');
  await page.locator('.sidebar .snav--codes').waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
  ok('«Ещё» открывает все разделы', (await page.locator('#menuToggle').getAttribute('aria-expanded')) === 'true'
    && await page.locator('.sidebar .snav--codes').isVisible());
  await Promise.all([page.waitForURL(/\/barcodes$/), page.click('.sidebar .snav--codes')]);
  ok('из «Ещё» → «Штрихкоды»', page.url().endsWith('/barcodes'));
  await page.click('.shell-user > summary');
  await Promise.all([page.waitForURL(/\/login/), page.click('.shell-user .logout-link')]);
  ok('выход → страница входа', page.url().includes('/login'));
  ok('за прогон ни одной ошибки JavaScript', jsErrors.length === 0, jsErrors.join(' | '));
} catch (e) {
  ok('прогон без исключений', false, String(e));
  // Если прогон оборвался в тёмной теме — вернуть светлую, чтобы демо-база осталась как была.
  await page.goto(`${BASE}/dashboard`).catch(() => {});
  const back = page.locator('.shell-top .ui-mode button[value=light][aria-pressed=false]');
  if (await back.count().catch(() => 0)) { await back.click().catch(() => {}); await page.waitForLoadState().catch(() => {}); }
} finally {
  // Уборка 7.8: тестовая продажа с возвратом, права кассира — к набору, записи журнала о правах.
  try {
    const toPurge = [testSaleId, ...uiSales].filter(Boolean);
    if (toPurge.length) {
      const out = execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'tests/purge_test_traces.php', `--sales=${toPurge.join(',')}`, '--apply'],
        { cwd: ROOT, encoding: 'utf8' });
      ok(`уборка: продажи №${toPurge.join(', ')} удалены, база сходится`, /Удалено/.test(out), out);
    }
    if (logFrom !== null) {
      sql(`DELETE FROM user_permissions WHERE user_id = (SELECT id FROM users WHERE username = '${CASH_LOGIN}')`);
      sql(`DELETE FROM activity_log WHERE id > ${logFrom} AND action = 'permissions_change'`);
    }
  } catch (e) {
    ok('уборка после 7.8', false, String(e));
  }
  await browser.close();
}

console.log(`\nПройдено: ${passed}, упало: ${failed}`);
process.exit(failed ? 1 : 0);
