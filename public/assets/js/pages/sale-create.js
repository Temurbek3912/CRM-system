/**
 * «Новая продажа»: поиск товаров и клиентов, корзина, рассрочка. Данные и тексты — из <script type="application/json" id="sale-data">
 * (View::data в sales/create.php): встроенных скриптов нет, CSP script-src 'self'.
 */
(function () {
    var cart = [];               // [{product_id, model, quantity, unit_price, stock}]
    var selectedClient = null;   // {id, full_name}
    var D = JSON.parse(document.getElementById('sale-data').textContent);
    var TRASH_ICON = D.trashIcon;
    var CURRENCY = D.currency;
    var MSG = D.msg;
    // Кассир продаёт только по цене из карточки (сервер это тоже проверяет): поле цены — только для чтения.
    var CAN_CHANGE_PRICE = !!D.canChangePrice;

    var fmt = function (v) { return (window.QP && QP.formatMoney ? QP.formatMoney(Math.round(v)) : Math.round(v).toLocaleString('ru-RU')) + ' ' + CURRENCY; };

    // Названия товаров и клиентов приходят из базы (их вводили сотрудники) и
    // вставляются в innerHTML — экранируем на всякий случай, чтобы символы
    // вроде < или & не ломали вёрстку и не выполнялись как код.
    function esc(s) {
        var div = document.createElement('div');
        div.textContent = String(s == null ? '' : s);
        return div.innerHTML;
    }

    // Для значений атрибутов: esc() кавычки не трогает, а название вроде Платье "Лейла" оборвало бы атрибут и позволило бы
    // внедрить разметку. Кавычки заменяем тоже.
    function escAttr(s) {
        return esc(s).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function debounce(fn, ms) {
        var t;
        var wrapped = function () {
            clearTimeout(t);
            var args = arguments;
            t = setTimeout(function () { fn.apply(null, args); }, ms);
        };
        // cancel() нужен, когда поле уже обработано (скан + Enter, выбор строки): иначе отложенный поиск оживёт на ПУСТОМ поле
        // и снова откроет весь список товаров/клиентов.
        wrapped.cancel = function () { clearTimeout(t); };
        return wrapped;
    }

    // Клавиатура и роли для выпадающего списка поиска (шаблон combobox/listbox). Строки по-прежнему создаются кодом ниже
    // (div.item с click); здесь они получают role=option и id, а ↓/↑/Enter/Escape работают через aria-activedescendant:
    // фокус остаётся в поле, поэтому набор текста и сканер не страдают. Enter срабатывает на строке ТОЛЬКО если её выбрали
    // стрелками; иначе всё как раньше (сканер: точный штрихкод + Enter добавляет товар сразу).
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
        // Строки пересоздаются при каждом поиске, список показывается/скрывается через style.display — следим за обоими.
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

    // ---------- Поиск товаров ----------
    var productSearch = document.getElementById('productSearch');
    var productResults = document.getElementById('productResults');
    enhanceDropdown(productSearch, productResults);   // раньше обработчика Enter у сканера: тот регистрируется ниже

    function renderProductDropdown(items) {
        productResults.innerHTML = '';
        if (!items.length) { productResults.style.display = 'none'; return; }
        items.forEach(function (p) {
            var div = document.createElement('div');
            div.className = 'item';
            div.style.display = 'flex';
            div.style.gap = '8px';
            div.style.alignItems = 'center';
            var thumb = p.photo
                ? '<img src="' + esc(p.photo) + '" alt="" style="width:28px;height:28px;border-radius:4px;object-fit:cover;flex-shrink:0;">'
                : '<div style="width:28px;height:28px;border-radius:4px;background:var(--paper);flex-shrink:0;"></div>';
            div.innerHTML = thumb + '<div><div>' + esc(p.model) + '</div><div class="muted">' + Number(p.sale_price).toLocaleString('ru-RU') + ' ' + CURRENCY + ' · ' + MSG.stockWord + ' ' + Number(p.qty_in_stock) + '</div></div>';
            div.addEventListener('click', function () { onProductInput.cancel(); searchGen++; addToCart(p); productResults.style.display = 'none'; productSearch.value = ''; });
            productResults.appendChild(div);
        });
        productResults.style.display = 'block';
    }

    // Если сервер не ответил или ответил ошибкой — говорим об этом, а не молчим: кассир, сканирующий штрихкоды,
    // иначе не поймёт, почему товар не добавился.
    function showSearchError(box) {
        box.innerHTML = '';
        var div = document.createElement('div');
        div.className = 'item muted';
        div.setAttribute('role', 'alert');
        div.textContent = MSG.searchFailed;
        box.appendChild(div);
        box.style.display = 'block';
    }

    // Поколение поиска: выбор товара или закрытие списка увеличивает его, и ответы на запросы, отправленные раньше,
    // отбрасываются. Иначе запоздалый ответ (клик в поле шлёт запрос и на focus, и на click) снова открывал список
    // поверх корзины уже после выбора товара.
    var searchGen = 0;
    function runProductSearch(q, onDone) {
        var gen = searchGen;
        fetch('/products/search?q=' + encodeURIComponent(q))
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (items) { if (gen === searchGen) onDone(items); })
            .catch(function () { if (gen === searchGen) showSearchError(productResults); });
    }
    // Вернуть фокус в поиск (сканер готов к следующему товару), не открывая список поверх корзины.
    var quietFocus = false;
    function focusSearchQuietly() { quietFocus = true; productSearch.focus(); quietFocus = false; }

    var onProductInput = debounce(function () {
        runProductSearch(productSearch.value.trim(), renderProductDropdown);
    }, 250);
    productSearch.addEventListener('input', onProductInput);

    // Клик в пустое поле — сразу показываем список товаров (по алфавиту),
    // не нужно сперва что-то напечатать, чтобы увидеть, что вообще есть.
    productSearch.addEventListener('focus', function () {
        if (quietFocus) return;
        runProductSearch(productSearch.value.trim(), renderProductDropdown);
    });
    // Клик по полю, которое уже в фокусе (список закрыли Escape или выбором товара), — открыть список снова.
    productSearch.addEventListener('click', function () {
        if (document.activeElement === productSearch && productResults.style.display !== 'block') {
            runProductSearch(productSearch.value.trim(), renderProductDropdown);
        }
    });

    // Сканер штрихкодов работает как быстрая клавиатура: печатает код и сразу
    // жмёт Enter. Ловим это и добавляем товар в корзину мгновенно — кассиру
    // не нужно ничего кликать, только сканировать один товар за другим.
    productSearch.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault(); // не даём Enter отправить всю форму продажи
        onProductInput.cancel(); // сканер печатает код и сразу жмёт Enter: отложенный поиск по набранному больше не нужен

        var q = productSearch.value.trim();
        if (!q) return;

        searchGen++; // ответы на прежние запросы (набор, фокус) больше не нужны
        runProductSearch(q, function (items) {
            var exact = items.find(function (p) { return p.barcode === q; });
            if (items.length === 1 || exact) {
                addToCart(exact || items[0]);
                productSearch.value = '';
                productResults.style.display = 'none';
            } else {
                // Несколько похожих товаров по названию — показываем список, пусть выберут сами.
                renderProductDropdown(items);
            }
        });
    });

    var lastTouchedIdx = null; // для короткой подсветки строки, которую только что тронули

    function addToCart(p) {
        var existing = cart.find(function (c) { return c.product_id === p.id; });
        if (existing) {
            if (existing.quantity < p.qty_in_stock) existing.quantity++;
            lastTouchedIdx = cart.indexOf(existing);
        } else {
            cart.push({ product_id: p.id, model: p.model, quantity: 1, unit_price: Number(p.sale_price), stock: p.qty_in_stock, payment_method: 'cash' });
            lastTouchedIdx = cart.length - 1;
        }
        renderCart();
    }

    function parseMoney(v) { return window.QP && QP.parseMoney ? QP.parseMoney(v) : (Number(String(v).replace(/\s/g, '').replace(',', '.')) || 0); }
    function tpl(s, vars) { return String(s || '').replace(/\{(\w+)\}/g, function (m, k) { return vars[k] != null ? vars[k] : m; }); }

    function renderCart() {
        var body = document.getElementById('cartBody');
        body.innerHTML = '';
        if (!cart.length) {
            body.innerHTML = '<tr id="cartEmptyRow" class="stack-note"><td colspan="6">' + esc(MSG.emptyCart) + '</td></tr>';
        }
        var total = 0, cashTotal = 0, creditTotal = 0, pieces = 0;
        cart.forEach(function (item, idx) {
            var lineTotal = item.quantity * item.unit_price;
            total += lineTotal;
            pieces += item.quantity;
            if (item.payment_method === 'installment') { creditTotal += lineTotal; } else { cashTotal += lineTotal; }

            var tr = document.createElement('tr');
            if (idx === lastTouchedIdx) { tr.className = 'just-added'; }
            tr.innerHTML =
                '<td><strong>' + esc(item.model) + '</strong><span class="sub">' + esc(tpl(MSG.inStock, { count: item.stock })) + '</span></td>' +
                '<td class="num"><input type="number" min="0" step="any" value="' + item.unit_price + '" data-idx="' + idx + '" class="priceInput" aria-label="' + escAttr(MSG.price + ': ' + item.model) + '"' + (CAN_CHANGE_PRICE ? '' : ' readonly tabindex="-1" title="' + escAttr(MSG.priceLocked) + '"') + '></td>' +
                '<td><span class="stepper">' +
                    '<button type="button" class="qtyStep" data-idx="' + idx + '" data-d="-1" aria-label="' + escAttr(MSG.less + ': ' + item.model) + '"' + (item.quantity <= 1 ? ' disabled' : '') + '>−</button>' +
                    '<input type="number" min="1" max="' + item.stock + '" value="' + item.quantity + '" data-idx="' + idx + '" class="qtyInput" aria-label="' + escAttr(MSG.qty + ': ' + item.model) + '">' +
                    '<button type="button" class="qtyStep" data-idx="' + idx + '" data-d="1" aria-label="' + escAttr(MSG.more + ': ' + item.model) + '"' + (item.quantity >= item.stock ? ' disabled' : '') + '>+</button>' +
                '</span></td>' +
                '<td class="num"><strong>' + fmt(lineTotal) + '</strong></td>' +
                '<td><label class="credit-toggle"><input type="checkbox" data-idx="' + idx + '" class="creditCheck" aria-label="' + escAttr(MSG.onCredit + ': ' + item.model) + '" ' + (item.payment_method === 'installment' ? 'checked' : '') + '> <span aria-hidden="true">' + esc(MSG.onCredit) + '</span></label></td>' +
                '<td><button type="button" class="btn btn-ghost cart-remove" data-idx="' + idx + '" title="' + escAttr(MSG.remove) + '" aria-label="' + escAttr(MSG.remove + ': ' + item.model) + '">' + TRASH_ICON + '</button></td>';
            body.appendChild(tr);
        });

        body.querySelectorAll('.qtyInput').forEach(function (el) {
            el.addEventListener('change', function () {
                var idx = Number(el.dataset.idx);
                var v = Math.max(1, Math.min(Number(el.value) || 1, cart[idx].stock));
                cart[idx].quantity = v;
                renderCart();
            });
        });
        body.querySelectorAll('.qtyStep').forEach(function (el) {
            el.addEventListener('click', function () {
                var idx = Number(el.dataset.idx);
                var v = cart[idx].quantity + Number(el.dataset.d);
                cart[idx].quantity = Math.max(1, Math.min(v, cart[idx].stock));
                renderCart();
                var again = document.querySelector('.qtyStep[data-idx="' + idx + '"][data-d="' + el.dataset.d + '"]');
                if (again && !again.disabled) { again.focus(); }
            });
        });
        body.querySelectorAll('.priceInput').forEach(function (el) {
            el.addEventListener('change', function () {
                var idx = Number(el.dataset.idx);
                cart[idx].unit_price = Math.max(0, Number(el.value) || 0);
                renderCart();
            });
        });
        body.querySelectorAll('.creditCheck').forEach(function (el) {
            el.addEventListener('change', function () {
                var idx = Number(el.dataset.idx);
                cart[idx].payment_method = el.checked ? 'installment' : 'cash';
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

        lastTouchedIdx = null; // подсветка должна сработать один раз, не при каждой перерисовке

        document.getElementById('itemsCount').textContent = '(' + pieces + ')';
        document.getElementById('subtotalPreview').textContent = fmt(total);
        document.getElementById('totalPreview').textContent = fmt(total);
        document.getElementById('saleSubmit').disabled = !cart.length;

        var splitBox = document.getElementById('splitPreview');
        var installmentFields = document.getElementById('installmentFields');
        var noCreditNote = document.getElementById('noCreditNote');
        var cashMethodBox = document.getElementById('cashMethodBox');

        var downNow = creditTotal > 0 ? Math.min(parseMoney(document.getElementById('down_payment').value), creditTotal) : 0;
        if (creditTotal > 0) {
            splitBox.style.display = 'block';
            document.getElementById('cashPreview').textContent = fmt(cashTotal + downNow);
            document.getElementById('creditPreview').textContent = fmt(creditTotal - downNow);
            lastNewCredit = creditTotal - downNow;
            updateLimitWarning(lastNewCredit);
            installmentFields.style.display = 'block';
            noCreditNote.style.display = 'none';
        } else {
            lastNewCredit = 0;
            updateLimitWarning(0);
            splitBox.style.display = 'none';
            installmentFields.style.display = 'none';
            noCreditNote.style.display = 'block';
        }

        // Блок «Оплата сейчас» нужен, если хоть что-то оплачивается прямо сейчас — наличная часть или первый взнос.
        nowAmount = cashTotal + downNow;
        cashMethodBox.style.display = nowAmount > 0 ? 'block' : 'none';
        document.getElementById('nowPreview').textContent = fmt(nowAmount);
        updateChange();
        updateMonthlyPreview(creditTotal);
    }

    // ---------- Получено / сдача (только подсказка кассиру, на сервер не уходит) ----------
    var nowAmount = 0;
    var receivedInput = document.getElementById('receivedInput');
    function updateChange() {
        var box = document.getElementById('changeBox');
        var shortEl = document.getElementById('shortPreview');
        var method = (document.querySelector('input[name=cash_payment_method]:checked') || {}).value;
        document.getElementById('receivedBox').hidden = method === 'card';
        var got = parseMoney(receivedInput.value);
        if (!receivedInput.value || method === 'card' || nowAmount <= 0) { box.hidden = true; shortEl.hidden = true; return; }
        if (got >= nowAmount) {
            box.hidden = false; shortEl.hidden = true;
            document.getElementById('changePreview').textContent = fmt(got - nowAmount);
        } else {
            box.hidden = true; shortEl.hidden = false;
            shortEl.textContent = tpl(MSG.short, { amount: fmt(nowAmount - got) });
        }
    }
    receivedInput.addEventListener('input', updateChange);
    document.getElementById('cashMethodBox').addEventListener('change', function (e) {
        if (e.target.name !== 'cash_payment_method') { return; }
        this.querySelectorAll('.segmented label').forEach(function (l) { l.classList.toggle('active', l.querySelector('input').checked); });
        updateChange();
    });

    // ---------- Поиск клиента ----------
    var clientSearch = document.getElementById('clientSearch');
    var clientResults = document.getElementById('clientResults');
    enhanceDropdown(clientSearch, clientResults);

    clientSearch.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault(); // не даём случайно отправить всю форму продажи
    });

    function selectClient(c) {
        selectedClient = c;
        document.getElementById('clientIdInput').value = c.id;
        var debt = Number(c.debt) || 0;
        var badge = debt > 0 ? '<span class="badge ' + (Number(c.overdue) > 0 ? 'danger' : 'warning') + '">' + esc(MSG.debt) + ' ' + esc(fmt(debt)) + (Number(c.overdue) > 0 ? ' · ' + esc(MSG.overdue) : '') + '</span>' : '';
        // Надёжность A/B/C/D и лимит долга (этап 4.2); сервер всё равно проверяет лимит сам.
        if (c.grade) { badge += ' <span class="badge grade grade-' + esc(String(c.grade).toLowerCase()) + '" title="' + escAttr(MSG.gradeTitle) + '">' + esc(c.grade) + '</span>'; }
        if (c.credit_limit !== null && c.credit_limit !== undefined) { badge += ' <span class="badge">' + esc(MSG.limit.replace('{limit}', fmt(Number(c.credit_limit)))) + '</span>'; }
        document.getElementById('selectedClient').innerHTML =
            '<div class="client-chip"><span class="client-chip-av" aria-hidden="true">' + esc(String(c.full_name || '?').charAt(0)) + '</span>' +
            '<div class="client-chip-main"><strong>' + esc(c.full_name) + '</strong><small>' + esc(c.phone1 || '') + '</small>' + badge + '</div>' +
            '<a href="#" id="clearClient">' + esc(MSG.changeLink) + '</a></div>';
        document.getElementById('clientSearchBox').hidden = true;
        updateLimitWarning(lastNewCredit);
        document.getElementById('clearClient').addEventListener('click', function (e) {
            e.preventDefault();
            clearClient();
            clientSearch.focus();
        });
    }
    function clearClient() {
        selectedClient = null;
        document.getElementById('clientIdInput').value = '';
        document.getElementById('selectedClient').innerHTML = '';
        document.getElementById('clientSearchBox').hidden = false;
        updateLimitWarning(0);
    }

    function runClientSearch(q) {
        fetch('/clients/search?q=' + encodeURIComponent(q))
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .catch(function () { showSearchError(clientResults); return null; })
            .then(function (items) {
                if (items === null) { return; }
                clientResults.innerHTML = '';
                if (!items.length) { clientResults.style.display = 'none'; return; }
                items.forEach(function (c) {
                    var div = document.createElement('div');
                    div.className = 'item';
                    div.innerHTML = '<div>' + esc(c.full_name) + '</div><div class="muted">' + esc(c.phone1) + (Number(c.debt) > 0 ? ' · ' + esc(MSG.debt) + ' ' + esc(fmt(Number(c.debt))) : '') + '</div>';
                    div.addEventListener('click', function () {
                        onClientInput.cancel();
                        selectClient(c);
                        clientResults.style.display = 'none';
                        clientSearch.value = '';
                    });
                    clientResults.appendChild(div);
                });
                clientResults.style.display = 'block';
            });
    }

    var onClientInput = debounce(function () {
        runClientSearch(clientSearch.value.trim());
    }, 250);
    clientSearch.addEventListener('input', onClientInput);

    // Клик в пустое поле — сразу показываем список клиентов (по алфавиту).
    clientSearch.addEventListener('focus', function () {
        runClientSearch(clientSearch.value.trim());
    });
    clientSearch.addEventListener('click', function () {
        if (document.activeElement === clientSearch && clientResults.style.display !== 'block') {
            runClientSearch(clientSearch.value.trim());
        }
    });

    // ---------- Рассрочка (поля показываются/скрываются из renderCart()) ----------
    var monthsInput = document.getElementById('months');
    function syncMonthChips() {
        document.querySelectorAll('.month-chips [data-months]').forEach(function (b) {
            var on = String(b.dataset.months) === String(monthsInput.value);
            b.classList.toggle('active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }
    document.querySelectorAll('.month-chips [data-months]').forEach(function (b) {
        b.addEventListener('click', function () { monthsInput.value = b.dataset.months; syncMonthChips(); renderCart(); });
    });
    monthsInput.addEventListener('input', function () { syncMonthChips(); renderCart(); });
    document.getElementById('down_payment').addEventListener('input', function () { renderCart(); });
    syncMonthChips();

    /** Предупреждение «сверх лимита» до отправки формы (кассиру сервер такую продажу не пропустит). */
    var lastNewCredit = 0;
    function updateLimitWarning(newCredit) {
        newCredit = Number(newCredit) || 0;
        var box = document.getElementById('limitWarning');
        var limit = selectedClient && selectedClient.credit_limit !== null && selectedClient.credit_limit !== undefined ? Number(selectedClient.credit_limit) : null;
        var after = (selectedClient ? Number(selectedClient.debt) || 0 : 0) + newCredit;
        if (limit === null || newCredit <= 0 || after <= limit + 0.5) { box.hidden = true; box.textContent = ''; return; }
        box.textContent = MSG.overLimit.replace('{debt}', fmt(after)).replace('{limit}', fmt(limit));
        box.hidden = false;
    }

    function updateMonthlyPreview(creditTotal) {
        if (!creditTotal) { document.getElementById('monthlyPreview').textContent = '—'; return; }
        var down = Math.min(parseMoney(document.getElementById('down_payment').value), creditTotal);
        var months = Math.max(1, Number(monthsInput.value) || 1);
        var monthly = Math.max(0, Math.round((creditTotal - down) / months));
        var first = new Date();
        var day = first.getDate();
        first.setDate(1);
        first.setMonth(first.getMonth() + 1);
        first.setDate(Math.min(day, new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()));
        var dd = ('0' + first.getDate()).slice(-2) + '.' + ('0' + (first.getMonth() + 1)).slice(-2) + '.' + first.getFullYear();
        document.getElementById('monthlyPreview').textContent = '≈ ' + fmt(monthly) + ' · ' + tpl(MSG.firstDue, { date: dd });
    }

    // ---------- Отправка формы ----------
    document.getElementById('saleForm').addEventListener('submit', function (e) {
        if (!cart.length) {
            e.preventDefault();
            alert(MSG.needProduct);
            return;
        }
        var creditTotal = cart.reduce(function (s, i) { return s + (i.payment_method === 'installment' ? i.quantity * i.unit_price : 0); }, 0);
        if (creditTotal > 0 && !selectedClient) {
            e.preventDefault();
            alert(MSG.needClient);
            clientSearch.focus();
            return;
        }
        document.getElementById('cartJsonInput').value = JSON.stringify(cart.map(function (i) {
            return { product_id: i.product_id, quantity: i.quantity, unit_price: i.unit_price, payment_method: i.payment_method };
        }));
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#productSearch') && !e.target.closest('#productResults')) { searchGen++; productResults.style.display = 'none'; }
        if (!e.target.closest('#clientSearch') && !e.target.closest('#clientResults')) clientResults.style.display = 'none';
    });

    // ---------- Горячие клавиши: F2 — товар, F4 — клиент, F9 — оформить ----------
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.altKey || e.metaKey) { return; }
        if (document.querySelector('.modal-backdrop[style*="flex"]')) { return; }   // открыто окно (поиск Ctrl+K и т. п.)
        if (e.key === 'F2') { e.preventDefault(); productSearch.focus(); productSearch.select(); runProductSearch(productSearch.value.trim(), renderProductDropdown); }
        else if (e.key === 'F4') { e.preventDefault(); if (selectedClient) { clearClient(); } clientSearch.focus(); }
        else if (e.key === 'F9') {
            e.preventDefault();
            var btn = document.getElementById('saleSubmit');
            if (!btn.disabled) { document.getElementById('saleForm').requestSubmit ? document.getElementById('saleForm').requestSubmit(btn) : btn.click(); }
        }
    });

    // Клиент из адреса (/sales/create?client=ID — кнопка «Новая продажа» в карточке клиента).
    if (D.initialClient) { selectClient(D.initialClient); }
    renderCart();
})();
