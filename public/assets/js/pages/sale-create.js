/**
 * «Продать» (этап 7.4): поле сканера, быстрые категории, корзина с −/+, покупатель («Без клиента» по умолчанию),
 * оплата Наличные / Карта / Рассрочка, «Покупатель дал» и сдача, условия рассрочки, «Оформить F9».
 * Данные и тексты — из <script type="application/json" id="sale-data"> (View::data в sales/create.php): встроенных
 * скриптов нет, CSP script-src 'self'. Деньги считает сервер (SaleService) — здесь только подсказки кассиру.
 */
(function () {
    var cart = [];               // [{product_id, model, photo, quantity, unit_price, stock, payment_method}]
    var selectedClient = null;   // строка из /clients/search: id, full_name, phone1, debt, overdue, grade, credit_limit
    var payMode = 'cash';        // 'cash' | 'card' | 'credit'
    var nowMethod = 'cash';      // чем платят сейчас при рассрочке (взнос и товары без «в долг»)
    var activeCat = '';          // быстрая категория ('' — все)
    var D = JSON.parse(document.getElementById('sale-data').textContent);
    var CURRENCY = D.currency;
    var MSG = D.msg;
    // Кассир продаёт только по цене из карточки (сервер это тоже проверяет): поле цены — только для чтения.
    var CAN_CHANGE_PRICE = !!D.canChangePrice;
    var form = document.getElementById('saleForm');

    function num(v) { return window.QP && QP.formatMoney ? QP.formatMoney(Math.round(v)) : Math.round(v).toLocaleString('ru-RU'); }
    function fmt(v) { return num(v) + ' ' + CURRENCY; }
    function parseMoney(v) { return window.QP && QP.parseMoney ? QP.parseMoney(v) : (Number(String(v).replace(/\s/g, '').replace(',', '.')) || 0); }
    function tpl(s, vars) { return String(s || '').replace(/\{(\w+)\}/g, function (m, k) { return vars[k] != null ? vars[k] : m; }); }

    // Названия товаров и клиентов приходят из базы (их вводили сотрудники) и вставляются в innerHTML — экранируем.
    function esc(s) {
        var div = document.createElement('div');
        div.textContent = String(s == null ? '' : s);
        return div.innerHTML;
    }
    // Для значений атрибутов кавычки тоже заменяем (название вроде Платье "Лейла" иначе оборвало бы атрибут).
    function escAttr(s) { return esc(s).replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function initials(s) {
        var w = String(s || '?').trim().split(/\s+/);
        return ((w[0] || '?').charAt(0) + (w[1] ? w[1].charAt(0) : '')).toUpperCase();
    }

    function debounce(fn, ms) {
        var t;
        var wrapped = function () {
            clearTimeout(t);
            var args = arguments;
            t = setTimeout(function () { fn.apply(null, args); }, ms);
        };
        // cancel() нужен, когда поле уже обработано (скан + Enter, выбор строки): иначе отложенный поиск оживёт на пустом поле.
        wrapped.cancel = function () { clearTimeout(t); };
        return wrapped;
    }

    // Клавиатура и роли для выпадающего списка товаров (шаблон combobox/listbox): ↓/↑/Enter/Escape через
    // aria-activedescendant — фокус остаётся в поле, набор и сканер не страдают. Enter срабатывает на строке ТОЛЬКО если
    // её выбрали стрелками; иначе сканер: точный штрихкод + Enter добавляет товар сразу.
    function enhanceDropdown(input, box) {
        var active = -1;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', box.id);
        input.setAttribute('aria-expanded', 'false');
        box.setAttribute('role', 'listbox');

        function isOpen() { return box.style.display === 'block'; }
        function options() {
            return Array.prototype.slice.call(box.querySelectorAll('.item')).filter(function (el) { return el.getAttribute('role') !== 'alert'; });
        }
        function setActive(i) {
            var opts = options();
            active = i;
            opts.forEach(function (el, k) {
                el.setAttribute('aria-selected', k === i ? 'true' : 'false');
                el.classList.toggle('active', k === i);
            });
            if (i >= 0 && opts[i]) {
                input.setAttribute('aria-activedescendant', opts[i].id);
                opts[i].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }
        function sync() {
            var opts = options();
            opts.forEach(function (el, k) {
                el.setAttribute('role', 'option');
                el.id = box.id + '-opt-' + k;
                el.setAttribute('aria-selected', 'false');
            });
            setActive(-1);
            input.setAttribute('aria-expanded', isOpen() && opts.length ? 'true' : 'false');
        }
        new MutationObserver(sync).observe(box, { childList: true, attributes: true, attributeFilter: ['style'] });

        input.addEventListener('keydown', function (e) {
            var opts = options();
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!isOpen() || !opts.length) { return; }
                e.preventDefault();
                var next = e.key === 'ArrowDown' ? active + 1 : active - 1;
                if (next >= opts.length) { next = 0; }
                if (next < 0) { next = opts.length - 1; }
                setActive(next);
            } else if (e.key === 'Escape') {
                if (isOpen()) { e.preventDefault(); box.style.display = 'none'; }
            } else if (e.key === 'Enter' && active >= 0 && opts[active]) {
                e.preventDefault();
                e.stopImmediatePropagation();
                opts[active].click();
            }
        });
    }

    // ---------- Поиск товаров и быстрые категории ----------
    var productSearch = document.getElementById('productSearch');
    var productResults = document.getElementById('productResults');
    enhanceDropdown(productSearch, productResults);   // раньше обработчика Enter у сканера: тот регистрируется ниже

    function thumbHtml(photo, name) {
        return photo
            ? '<img class="sell-thumb" src="' + escAttr(photo) + '" alt="">'
            : '<span class="sell-thumb" aria-hidden="true">' + esc(initials(name)) + '</span>';
    }

    function renderProductDropdown(items) {
        productResults.innerHTML = '';
        if (!items.length) { productResults.style.display = 'none'; return; }
        items.forEach(function (p) {
            var div = document.createElement('div');
            div.className = 'item sell-pitem';
            // Этап 7.7: qty_in_stock — в магазине; товар только на складе виден, но с подсказкой «перенесите в магазин».
            var onlyWh = onlyInWarehouse(p);
            div.innerHTML = thumbHtml(p.photo, p.model) + '<div><div>' + esc(p.model) + '</div><div class="muted">' + esc(fmt(Number(p.sale_price))) + ' · '
                + (onlyWh ? '<span class="sell-wh">' + esc(whText(p)) + '</span>' : esc(MSG.stockWord) + ' ' + Number(p.qty_in_stock)) + '</div></div>';
            div.addEventListener('click', function () {
                onProductInput.cancel(); searchGen++;
                if (!addToCart(p)) { return; }
                productResults.style.display = 'none'; productSearch.value = ''; focusSearchQuietly();
            });
            productResults.appendChild(div);
        });
        productResults.style.display = 'block';
    }

    // Сервер не ответил или ответил ошибкой — говорим об этом: кассир со сканером иначе не поймёт, почему товар не добавился.
    function showSearchNote(text) {
        productResults.innerHTML = '';
        var div = document.createElement('div');
        div.className = 'item muted';
        div.setAttribute('role', 'alert');
        div.textContent = text;
        productResults.appendChild(div);
        productResults.style.display = 'block';
    }

    // Поколение поиска: выбор товара или закрытие списка увеличивает его, и ответы на прежние запросы отбрасываются
    // (иначе запоздалый ответ снова открывал список поверх корзины).
    var searchGen = 0;
    function runProductSearch(q, onDone, cat) {
        var gen = searchGen;
        var url = '/products/search?q=' + encodeURIComponent(q);
        // Категория — только для просмотра (пустое поле): набранное слово и скан ищут по всем товарам.
        if (cat && !q) { url += '&cat=' + encodeURIComponent(cat); }
        fetch(url)
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (items) { if (gen === searchGen) onDone(items); })
            .catch(function () { if (gen === searchGen) showSearchNote(MSG.searchFailed); });
    }
    var quietFocus = false;
    function focusSearchQuietly() { quietFocus = true; productSearch.focus(); quietFocus = false; }
    function browse() { runProductSearch(productSearch.value.trim(), renderProductDropdown, activeCat); }

    var onProductInput = debounce(browse, 250);
    productSearch.addEventListener('input', onProductInput);
    // Клик в пустое поле — сразу список товаров (по алфавиту или выбранной категории).
    productSearch.addEventListener('focus', function () { if (!quietFocus) browse(); });
    productSearch.addEventListener('click', function () {
        if (document.activeElement === productSearch && productResults.style.display !== 'block') { browse(); }
    });

    // Сканер работает как быстрая клавиатура: печатает код и жмёт Enter — товар сразу в корзину.
    function addByCode(q) {
        searchGen++;   // ответы на прежние запросы (набор, фокус) больше не нужны
        runProductSearch(q, function (items) {
            var exact = items.find(function (p) { return p.barcode === q; });
            if (items.length === 1 || exact) {
                if (!addToCart(exact || items[0])) { return; }
                productSearch.value = '';
                productResults.style.display = 'none';
            } else if (!items.length) {
                showSearchNote(tpl(MSG.notFound, { code: q }));
            } else {
                renderProductDropdown(items);   // несколько похожих по названию — пусть выберут сами
            }
        });
    }
    productSearch.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();   // Enter не отправляет всю форму продажи
        onProductInput.cancel();
        var q = productSearch.value.trim();
        if (q) { addByCode(q); }
    });

    Array.prototype.forEach.call(document.querySelectorAll('.sell-cat'), function (b) {
        b.addEventListener('click', function () {
            activeCat = b.getAttribute('data-cat') || '';
            Array.prototype.forEach.call(document.querySelectorAll('.sell-cat'), function (o) {
                var on = o === b;
                o.classList.toggle('on', on);
                o.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            productSearch.value = '';
            searchGen++;
            focusSearchQuietly();
            browse();
        });
    });

    // ---------- Корзина ----------
    var lastTouchedIdx = null;   // короткая подсветка строки, которую только что тронули

    function onlyInWarehouse(p) { return Number(p.qty_in_stock) <= 0 && Number(p.qty_wh) > 0; }
    function whText(p) { return tpl(MSG.inWarehouse, { n: Number(p.qty_wh) }); }

    // false — товар не добавлен (лежит только на складе): подсказка остаётся в списке под поиском.
    function addToCart(p) {
        if (onlyInWarehouse(p)) {
            showSearchNote(p.model + ': ' + whText(p));
            return false;
        }
        var id = Number(p.id);
        var existing = cart.find(function (c) { return c.product_id === id; });
        if (existing) {
            if (existing.quantity < existing.stock) existing.quantity++;
            lastTouchedIdx = cart.indexOf(existing);
        } else {
            cart.push({ product_id: id, model: p.model, photo: p.photo || '', quantity: 1, unit_price: Number(p.sale_price),
                stock: Number(p.qty_in_stock), payment_method: payMode === 'credit' ? 'installment' : 'cash' });
            lastTouchedIdx = cart.length - 1;
        }
        renderCart();
        return true;
    }

    function totals() {
        var t = { total: 0, cash: 0, credit: 0, pieces: 0 };
        cart.forEach(function (i) {
            var line = i.quantity * i.unit_price;
            t.total += line;
            t.pieces += i.quantity;
            if (i.payment_method === 'installment') { t.credit += line; } else { t.cash += line; }
        });
        return t;
    }

    function renderCart() {
        var body = document.getElementById('cartBody');
        body.innerHTML = '';
        if (!cart.length) {
            body.innerHTML = '<tr id="cartEmptyRow" class="stack-note"><td colspan="6">' + esc(MSG.emptyCart) + '</td></tr>';
        }
        cart.forEach(function (item, idx) {
            var tr = document.createElement('tr');
            if (idx === lastTouchedIdx) { tr.className = 'just-added'; }
            tr.innerHTML =
                '<td><div class="sell-name">' + thumbHtml(item.photo, item.model) + '<div><strong>' + esc(item.model) + '</strong><span class="sub">' + esc(tpl(MSG.inStock, { count: item.stock })) + '</span></div></div></td>' +
                '<td class="num"><input type="number" min="0" step="any" value="' + item.unit_price + '" data-idx="' + idx + '" class="priceInput" aria-label="' + escAttr(MSG.price + ': ' + item.model) + '"' + (CAN_CHANGE_PRICE ? '' : ' readonly tabindex="-1" title="' + escAttr(MSG.priceLocked) + '"') + '></td>' +
                '<td><span class="stepper">' +
                    '<button type="button" class="qtyStep" data-idx="' + idx + '" data-d="-1" aria-label="' + escAttr(MSG.less + ': ' + item.model) + '"' + (item.quantity <= 1 ? ' disabled' : '') + '>−</button>' +
                    '<input type="number" min="1" max="' + item.stock + '" value="' + item.quantity + '" data-idx="' + idx + '" class="qtyInput" aria-label="' + escAttr(MSG.qty + ': ' + item.model) + '">' +
                    '<button type="button" class="qtyStep" data-idx="' + idx + '" data-d="1" aria-label="' + escAttr(MSG.more + ': ' + item.model) + '"' + (item.quantity >= item.stock ? ' disabled' : '') + '>+</button>' +
                '</span></td>' +
                '<td class="num"><strong>' + fmt(item.quantity * item.unit_price) + '</strong></td>' +
                '<td class="sell-col-credit"><label class="credit-toggle"><input type="checkbox" data-idx="' + idx + '" class="creditCheck" aria-label="' + escAttr(MSG.onCredit + ': ' + item.model) + '" ' + (item.payment_method === 'installment' ? 'checked' : '') + '> <span aria-hidden="true">' + esc(MSG.onCredit) + '</span></label></td>' +
                '<td><button type="button" class="ui-btn ui-btn--ghost ui-btn--icon ui-btn--sm cart-remove" data-idx="' + idx + '" title="' + escAttr(MSG.remove) + '" aria-label="' + escAttr(MSG.remove + ': ' + item.model) + '">' + D.trashIcon + '</button></td>';
            body.appendChild(tr);
        });

        body.querySelectorAll('.qtyInput').forEach(function (el) {
            el.addEventListener('change', function () {
                var idx = Number(el.dataset.idx);
                cart[idx].quantity = Math.max(1, Math.min(Number(el.value) || 1, cart[idx].stock));
                renderCart();
            });
        });
        body.querySelectorAll('.qtyStep').forEach(function (el) {
            el.addEventListener('click', function () {
                var idx = Number(el.dataset.idx);
                cart[idx].quantity = Math.max(1, Math.min(cart[idx].quantity + Number(el.dataset.d), cart[idx].stock));
                renderCart();
                var again = document.querySelector('.qtyStep[data-idx="' + idx + '"][data-d="' + el.dataset.d + '"]');
                if (again && !again.disabled) { again.focus(); }
            });
        });
        body.querySelectorAll('.priceInput').forEach(function (el) {
            el.addEventListener('change', function () {
                cart[Number(el.dataset.idx)].unit_price = Math.max(0, Number(el.value) || 0);
                renderCart();
            });
        });
        body.querySelectorAll('.creditCheck').forEach(function (el) {
            el.addEventListener('change', function () {
                cart[Number(el.dataset.idx)].payment_method = el.checked ? 'installment' : 'cash';
                renderCart();
            });
        });
        body.querySelectorAll('button.cart-remove').forEach(function (el) {
            el.addEventListener('click', function () {
                cart.splice(Number(el.dataset.idx), 1);
                lastTouchedIdx = null;
                renderCart();
                focusSearchQuietly();
            });
        });
        lastTouchedIdx = null;   // подсветка срабатывает один раз
        update();
    }

    // ---------- Панель оплаты ----------
    var nowAmount = 0;
    var lastNewCredit = 0;
    var receivedInput = document.getElementById('receivedInput');
    var downInput = document.getElementById('down_payment');
    var monthsInput = document.getElementById('months');

    function effectiveMethod() { return payMode === 'card' ? 'card' : (payMode === 'credit' ? nowMethod : 'cash'); }

    function update() {
        var t = totals();
        var down = t.credit > 0 ? Math.min(parseMoney(downInput.value), t.credit) : 0;
        nowAmount = t.cash + down;
        lastNewCredit = t.credit - down;

        document.getElementById('itemsCount').textContent = t.pieces ? tpl(MSG.items, { n: t.pieces }) : '';
        document.getElementById('totalPreview').textContent = fmt(t.total);
        document.getElementById('saleSubmit').disabled = !cart.length;

        var credit = payMode === 'credit';
        form.classList.toggle('sell--credit', credit);
        document.getElementById('creditBox').hidden = !credit;
        document.getElementById('nowMethodBox').hidden = !(credit && nowAmount > 0);
        var split = document.getElementById('splitPreview');
        split.hidden = !(credit && t.credit > 0);
        document.getElementById('cashPreview').textContent = fmt(nowAmount);
        document.getElementById('creditPreview').textContent = fmt(lastNewCredit);
        document.getElementById('cashMethodInput').value = effectiveMethod();

        // «Покупатель дал» — только когда сейчас платят наличными.
        document.getElementById('givenBox').hidden = !(nowAmount > 0 && effectiveMethod() === 'cash');
        renderGiven();
        updateChange();
        updateMonthly(t.credit, down);
        updateLimitWarning(credit ? lastNewCredit : 0);
        renderClient();
    }

    // Быстрые суммы: ровно без сдачи и ближайшие круглые купюрами (50 000, 100 000, 500 000, 1 000 000).
    var givenFor = -1;
    function renderGiven() {
        var box = document.getElementById('givenQuick');
        if (givenFor !== nowAmount) {
            givenFor = nowAmount;
            box.innerHTML = '';
            if (nowAmount > 0) {
                var opts = [nowAmount];
                [50000, 100000, 500000, 1000000].forEach(function (step) {
                    var v = Math.ceil(nowAmount / step) * step;
                    if (opts.length < 4 && v > nowAmount && opts.indexOf(v) < 0) { opts.push(v); }
                });
                opts.forEach(function (v, i) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.setAttribute('data-given', String(v));
                    b.textContent = num(v);
                    if (i === 0) { b.title = MSG.exact; }
                    b.addEventListener('click', function () { receivedInput.value = num(v); updateChange(); });
                    box.appendChild(b);
                });
            }
        }
        var got = Math.round(parseMoney(receivedInput.value));
        Array.prototype.forEach.call(box.querySelectorAll('button'), function (b) {
            var on = receivedInput.value !== '' && Number(b.getAttribute('data-given')) === got;
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    // Получено / сдача — только подсказка кассиру, на сервер не уходит.
    function updateChange() {
        var box = document.getElementById('changeBox');
        var shortEl = document.getElementById('shortPreview');
        var got = parseMoney(receivedInput.value);
        renderGiven();
        if (!receivedInput.value || effectiveMethod() !== 'cash' || nowAmount <= 0) { box.hidden = true; shortEl.hidden = true; return; }
        if (got >= nowAmount) {
            box.hidden = false; shortEl.hidden = true;
            document.getElementById('changePreview').textContent = fmt(got - nowAmount);
        } else {
            box.hidden = true; shortEl.hidden = false;
            shortEl.textContent = tpl(MSG.short, { amount: fmt(nowAmount - got) });
        }
    }
    receivedInput.addEventListener('input', updateChange);

    function pressGroup(selector, attr, value) {
        Array.prototype.forEach.call(document.querySelectorAll(selector), function (b) {
            var on = b.getAttribute(attr) === String(value);
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function setPayMode(mode) {
        payMode = mode;
        pressGroup('.sell-pay3 [data-pay]', 'data-pay', mode);
        // Рассрочка: все товары «в долг» (галочкой можно оставить часть за наличные — смешанная); иначе всё сразу.
        cart.forEach(function (i) { i.payment_method = mode === 'credit' ? 'installment' : 'cash'; });
        renderCart();
        if (mode === 'credit' && !selectedClient) { openClientModal(); }
    }
    Array.prototype.forEach.call(document.querySelectorAll('.sell-pay3 [data-pay]'), function (b) {
        b.addEventListener('click', function () { setPayMode(b.getAttribute('data-pay')); });
    });
    Array.prototype.forEach.call(document.querySelectorAll('.sell-seg2 [data-now]'), function (b) {
        b.addEventListener('click', function () {
            nowMethod = b.getAttribute('data-now');
            pressGroup('.sell-seg2 [data-now]', 'data-now', nowMethod);
            update();
        });
    });

    // ---------- Рассрочка: срок плитками, взнос, «каждый месяц» ----------
    Array.prototype.forEach.call(document.querySelectorAll('.sell-terms [data-months]'), function (b) {
        b.addEventListener('click', function () {
            monthsInput.value = b.getAttribute('data-months');
            pressGroup('.sell-terms [data-months]', 'data-months', monthsInput.value);
            update();
        });
    });
    downInput.addEventListener('input', update);

    function updateMonthly(creditTotal, down) {
        var out = document.getElementById('monthlyPreview');
        var due = document.getElementById('firstDuePreview');
        if (!creditTotal) { out.textContent = '—'; due.textContent = ''; return; }
        var months = Math.max(1, Number(monthsInput.value) || 1);
        out.textContent = '≈ ' + fmt(Math.max(0, Math.round((creditTotal - down) / months)));
        var first = new Date();
        var day = first.getDate();
        first.setDate(1);
        first.setMonth(first.getMonth() + 1);
        first.setDate(Math.min(day, new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()));
        var dd = ('0' + first.getDate()).slice(-2) + '.' + ('0' + (first.getMonth() + 1)).slice(-2) + '.' + first.getFullYear();
        due.textContent = tpl(MSG.firstDue, { date: dd });
    }

    /** Предупреждение «сверх лимита» до отправки формы (кассиру сервер такую продажу не пропустит). */
    function updateLimitWarning(newCredit) {
        var box = document.getElementById('limitWarning');
        var c = selectedClient;
        var limit = c && c.credit_limit !== null && c.credit_limit !== undefined ? Number(c.credit_limit) : null;
        var after = (c ? Number(c.debt) || 0 : 0) + (Number(newCredit) || 0);
        if (limit === null || newCredit <= 0 || after <= limit + 0.5) { box.hidden = true; box.textContent = ''; return; }
        box.textContent = tpl(MSG.overLimit, { debt: fmt(after), limit: fmt(limit) });
        box.hidden = false;
    }

    // ---------- Покупатель ----------
    function clientBadges(c) {
        var debt = Number(c.debt) || 0;
        var h = debt > 0
            ? '<span class="ui-chip ui-chip--sm ' + (Number(c.overdue) > 0 ? 'ui-chip--bad' : 'ui-chip--warn') + '">' + esc(MSG.debt) + ' ' + esc(fmt(debt)) + (Number(c.overdue) > 0 ? ' · ' + esc(MSG.overdue) : '') + '</span>'
            : '<span class="ui-chip ui-chip--sm ui-chip--ok">' + esc(MSG.noDebt) + '</span>';
        // Надёжность A/B/C/D и лимит долга (этап 4.2); сервер всё равно проверяет лимит сам.
        if (c.grade) { h += ' <span class="badge grade grade-' + esc(String(c.grade).toLowerCase()) + '" title="' + escAttr(MSG.gradeTitle) + '">' + esc(c.grade) + '</span>'; }
        if (c.credit_limit !== null && c.credit_limit !== undefined) { h += ' <span class="ui-chip ui-chip--sm">' + esc(tpl(MSG.limit, { limit: fmt(Number(c.credit_limit)) })) + '</span>'; }
        return h;
    }

    function renderClient() {
        var box = document.getElementById('clientBox');
        var c = selectedClient;
        if (!c) {
            var need = payMode === 'credit';
            box.innerHTML = '<div class="sell-client sell-client--none' + (need ? ' sell-client--need' : '') + '">' +
                '<span class="sell-ava" aria-hidden="true">' + (need ? D.alertIcon : D.userIcon) + '</span>' +
                '<span class="sell-client__t"><b>' + esc(MSG.noClient) + '</b><small>' + esc(need ? MSG.needClientSub : MSG.noClientSub) + '</small></span>' +
                '<button type="button" class="ui-btn ui-btn--sm' + (need ? ' ui-btn--primary' : '') + '" data-client-open aria-keyshortcuts="F4">' + D.plusIcon + esc(MSG.addClient) + '</button></div>';
        } else {
            box.innerHTML = '<div class="sell-client">' +
                '<span class="sell-ava" aria-hidden="true">' + esc(initials(c.full_name)) + '</span>' +
                '<span class="sell-client__t"><b>' + esc(c.full_name) + '</b><small>' + esc(c.phone1 || '') + '</small><span class="sell-badges">' + clientBadges(c) + '</span></span>' +
                '<span class="sell-client__acts"><button type="button" class="ui-btn ui-btn--sm" data-client-open aria-keyshortcuts="F4">' + esc(MSG.changeClient) + '</button>' +
                '<button type="button" class="ui-btn ui-btn--sm ui-btn--ghost" data-client-clear>' + esc(MSG.removeClient) + '</button></span></div>';
        }
    }
    document.getElementById('clientBox').addEventListener('click', function (e) {
        if (e.target.closest('[data-client-open]')) { openClientModal(); }
        else if (e.target.closest('[data-client-clear]')) { selectClient(null); }
    });

    function selectClient(c) {
        selectedClient = c;
        document.getElementById('clientIdInput').value = c ? c.id : '';
        update();
    }

    // ---------- Окно «Кто покупает в рассрочку?» ----------
    var modal = document.getElementById('clientModal');
    var clientSearch = document.getElementById('clientSearch');
    var clientResults = document.getElementById('clientResults');
    var pickPane = document.getElementById('clientPickPane');
    var newPane = document.getElementById('clientNewPane');

    function showPane(isNew) {
        pickPane.hidden = !!isNew;
        if (newPane) { newPane.hidden = !isNew; }
        var first = isNew ? document.getElementById('qcName') : clientSearch;
        if (first) { first.focus(); }
    }
    function openClientModal() {
        clientSearch.value = '';
        showPane(false);
        modal.style.display = 'flex';
        runClientSearch('');
        setTimeout(function () { clientSearch.focus(); }, 0);
    }
    function closeClientModal() { modal.style.display = 'none'; }
    modal.querySelector('.modal-close').addEventListener('click', closeClientModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) { closeClientModal(); } });

    var clientGen = 0;
    var lastClients = [];
    function runClientSearch(q) {
        var gen = ++clientGen;
        fetch('/clients/search?q=' + encodeURIComponent(q))
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (items) { if (gen === clientGen) { renderClientList(items); } })
            .catch(function () { if (gen === clientGen) { clientResults.innerHTML = '<p class="field-hint danger" role="alert">' + esc(MSG.searchFailed) + '</p>'; } });
    }
    function renderClientList(items) {
        lastClients = items;
        clientResults.innerHTML = '';
        if (!items.length) {
            clientResults.innerHTML = '<p class="field-hint">' + esc(MSG.nobody) + '</p>';
            return;
        }
        items.forEach(function (c) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'sell-citem';
            b.innerHTML = '<span class="sell-ava" aria-hidden="true">' + esc(initials(c.full_name)) + '</span>' +
                '<span class="sell-client__t"><b>' + esc(c.full_name) + '</b><small>' + esc(c.phone1 || '') + '</small><span class="sell-badges">' + clientBadges(c) + '</span></span>';
            b.addEventListener('click', function () { pickClient(c); });
            clientResults.appendChild(b);
        });
    }
    function pickClient(c) {
        closeClientModal();
        selectClient(c);
        focusSearchQuietly();
    }
    var onClientInput = debounce(function () { runClientSearch(clientSearch.value.trim()); }, 250);
    clientSearch.addEventListener('input', onClientInput);
    clientSearch.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();   // не отправлять форму продажи
            if (lastClients.length === 1) { pickClient(lastClients[0]); }
            else { var f = clientResults.querySelector('.sell-citem'); if (f) { f.focus(); } }
        } else if (e.key === 'ArrowDown') {
            var first = clientResults.querySelector('.sell-citem');
            if (first) { e.preventDefault(); first.focus(); }
        }
    });
    clientResults.addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
        var list = Array.prototype.slice.call(clientResults.querySelectorAll('.sell-citem'));
        var i = list.indexOf(document.activeElement);
        if (i < 0) { return; }
        e.preventDefault();
        if (e.key === 'ArrowUp' && i === 0) { clientSearch.focus(); return; }
        var next = list[Math.max(0, Math.min(list.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))];
        if (next) { next.focus(); }
    });

    // Новый клиент: имя и телефон → POST /clients/quick (право «Добавлять клиентов»), сразу выбран.
    if (newPane) {
        var qcError = document.getElementById('qcError');
        var qcSave = document.getElementById('qcSave');
        document.getElementById('newClientBtn').addEventListener('click', function () {
            var q = clientSearch.value.trim();
            var name = document.getElementById('qcName');
            var phone = document.getElementById('qcPhone');
            name.value = /\d/.test(q) ? '' : q;
            phone.value = /\d/.test(q) ? q : '';
            qcError.hidden = true;
            showPane(true);
        });
        document.getElementById('qcBack').addEventListener('click', function () { showPane(false); });
        var showError = function (html) { qcError.innerHTML = html; qcError.hidden = false; };
        var save = function () {
            var fd = new FormData();
            fd.append('_csrf', form.querySelector('input[name=_csrf]').value);
            fd.append('full_name', document.getElementById('qcName').value.trim());
            fd.append('phone1', document.getElementById('qcPhone').value.trim());
            qcSave.disabled = true;
            fetch('/clients/quick', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, j: j }; }); })
                .then(function (res) {
                    qcSave.disabled = false;
                    if (res.status === 200 && res.j.client) { pickClient(res.j.client); return; }
                    if (res.status === 409 && res.j.existing) {
                        var ex = res.j.existing;
                        showError(esc(tpl(MSG.exists, { name: ex.full_name })) + ' <button type="button" class="ui-btn ui-btn--sm" id="qcPickExisting">' + esc(MSG.pickThis) + '</button>');
                        document.getElementById('qcPickExisting').addEventListener('click', function () { pickClient(ex); });
                        return;
                    }
                    showError(esc((res.j.errors || [MSG.saveFailed]).join(' ')));
                })
                .catch(function () { qcSave.disabled = false; showError(esc(MSG.saveFailed)); });
        };
        qcSave.addEventListener('click', save);
        ['qcName', 'qcPhone'].forEach(function (id) {
            document.getElementById(id).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        });
    }

    // ---------- Камера как сканер (телефон) ----------
    var camBtn = document.getElementById('scanCamera');
    var camModal = document.getElementById('cameraModal');
    var camStream = null;
    var camTimer = null;
    function stopCamera() {
        clearTimeout(camTimer);
        if (camStream) { camStream.getTracks().forEach(function (t) { t.stop(); }); camStream = null; }
        camModal.style.display = 'none';
    }
    if ('BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        camBtn.hidden = false;
        camModal.querySelector('.modal-close').addEventListener('click', stopCamera);
        camModal.addEventListener('click', function (e) { if (e.target === camModal) { stopCamera(); } });
        camBtn.addEventListener('click', function () {
            var video = document.getElementById('cameraVideo');
            var msg = document.getElementById('cameraMsg');
            msg.textContent = '';
            camModal.style.display = 'flex';
            var detector;
            try { detector = new window.BarcodeDetector(); } catch (e) { msg.textContent = MSG.camUnavailable; return; }
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
                camStream = stream;
                video.srcObject = stream;
                video.play();
                var tick = function () {
                    if (!camStream) { return; }
                    detector.detect(video).then(function (codes) {
                        var code = codes && codes[0] && codes[0].rawValue;
                        if (code) { stopCamera(); addByCode(String(code).trim()); focusSearchQuietly(); return; }
                        camTimer = setTimeout(tick, 250);
                    }).catch(function () { camTimer = setTimeout(tick, 400); });
                };
                tick();
            }).catch(function () { msg.textContent = MSG.camDenied; });
        });
    }

    // ---------- Отправка формы ----------
    form.addEventListener('submit', function (e) {
        if (!cart.length) {
            e.preventDefault();
            alert(MSG.needProduct);
            return;
        }
        var t = totals();
        if (t.credit > 0 && !selectedClient) {   // рассрочка без клиента — сначала выбрать (сервер тоже не пропустит)
            e.preventDefault();
            openClientModal();
            return;
        }
        document.getElementById('cashMethodInput').value = effectiveMethod();
        document.getElementById('cartJsonInput').value = JSON.stringify(cart.map(function (i) {
            return { product_id: i.product_id, quantity: i.quantity, unit_price: i.unit_price, payment_method: i.payment_method };
        }));
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#productSearch') && !e.target.closest('#productResults') && !e.target.closest('.sell-cat')) { searchGen++; productResults.style.display = 'none'; }
    });

    // ---------- Горячие клавиши: F2 — товар, F4 — клиент, F9 — оформить ----------
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.altKey || e.metaKey) { return; }
        if (document.querySelector('.modal-backdrop[style*="flex"]')) { return; }   // открыто окно (клиент, камера, Ctrl+K)
        if (e.key === 'F2') { e.preventDefault(); productSearch.focus(); productSearch.select(); browse(); }
        else if (e.key === 'F4') { e.preventDefault(); openClientModal(); }
        else if (e.key === 'F9') {
            e.preventDefault();
            var btn = document.getElementById('saleSubmit');
            if (!btn.disabled) { form.requestSubmit ? form.requestSubmit(btn) : btn.click(); }
        }
    });

    // Клиент из адреса (/sales/create?client=ID — «Новая продажа» в карточке клиента).
    if (D.initialClient) { selectedClient = D.initialClient; document.getElementById('clientIdInput').value = D.initialClient.id; }
    renderCart();
})();
