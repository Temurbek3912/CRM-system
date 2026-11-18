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

    var fmt = function (v) { return Math.round(v).toLocaleString('ru-RU') + ' ' + CURRENCY; };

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
            div.addEventListener('click', function () { onProductInput.cancel(); addToCart(p); productResults.style.display = 'none'; productSearch.value = ''; });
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

    function runProductSearch(q, onDone) {
        fetch('/products/search?q=' + encodeURIComponent(q))
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (items) { onDone(items); })
            .catch(function () { showSearchError(productResults); });
    }

    var onProductInput = debounce(function () {
        runProductSearch(productSearch.value.trim(), renderProductDropdown);
    }, 250);
    productSearch.addEventListener('input', onProductInput);

    // Клик в пустое поле — сразу показываем список товаров (по алфавиту),
    // не нужно сперва что-то напечатать, чтобы увидеть, что вообще есть.
    productSearch.addEventListener('focus', function () {
        runProductSearch(productSearch.value.trim(), renderProductDropdown);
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

    function renderCart() {
        var body = document.getElementById('cartBody');
        body.innerHTML = '';
        if (!cart.length) {
            body.innerHTML = '<tr id="cartEmptyRow" class="stack-note"><td colspan="6" style="color:var(--ink-secondary);">' + MSG.emptyCart + '</td></tr>';
        }
        var total = 0, cashTotal = 0, creditTotal = 0;
        cart.forEach(function (item, idx) {
            var lineTotal = item.quantity * item.unit_price;
            total += lineTotal;
            if (item.payment_method === 'installment') { creditTotal += lineTotal; } else { cashTotal += lineTotal; }

            var tr = document.createElement('tr');
            if (idx === lastTouchedIdx) { tr.className = 'just-added'; }
            tr.innerHTML =
                '<td>' + esc(item.model) + '</td>' +
                '<td><input type="number" min="1" max="' + item.stock + '" value="' + item.quantity + '" data-idx="' + idx + '" class="qtyInput" aria-label="' + escAttr(MSG.qty + ': ' + item.model) + '" style="padding:6px;"></td>' +
                '<td><input type="number" min="0" step="any" value="' + item.unit_price + '" data-idx="' + idx + '" class="priceInput" aria-label="' + escAttr(MSG.price + ': ' + item.model) + '"' + (CAN_CHANGE_PRICE ? '' : ' readonly tabindex="-1" title="' + escAttr(MSG.priceLocked) + '"') + ' style="padding:6px;"></td>' +
                '<td>' + fmt(lineTotal) + '</td>' +
                '<td style="text-align:center;"><input type="checkbox" data-idx="' + idx + '" class="creditCheck" aria-label="' + escAttr(MSG.onCredit + ': ' + item.model) + '" ' + (item.payment_method === 'installment' ? 'checked' : '') + '></td>' +
                '<td><button type="button" class="btn btn-ghost" data-idx="' + idx + '" title="' + escAttr(MSG.remove) + '" aria-label="' + escAttr(MSG.remove + ': ' + item.model) + '" style="padding:4px 10px; color:var(--danger);">' + TRASH_ICON + '</button></td>';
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
        body.querySelectorAll('button[data-idx]').forEach(function (el) {
            el.addEventListener('click', function () {
                cart.splice(Number(el.dataset.idx), 1);
                lastTouchedIdx = null;
                renderCart();
            });
        });

        lastTouchedIdx = null; // подсветка должна сработать один раз, не при каждой перерисовке

        document.getElementById('totalPreview').textContent = fmt(total);

        var splitBox = document.getElementById('splitPreview');
        var installmentFields = document.getElementById('installmentFields');
        var noCreditNote = document.getElementById('noCreditNote');
        var cashMethodBox = document.getElementById('cashMethodBox');

        if (creditTotal > 0) {
            splitBox.style.display = 'block';
            document.getElementById('cashPreview').textContent = fmt(cashTotal);
            document.getElementById('creditPreview').textContent = fmt(creditTotal);
            installmentFields.style.display = 'block';
            noCreditNote.style.display = 'none';
        } else {
            splitBox.style.display = 'none';
            installmentFields.style.display = 'none';
            noCreditNote.style.display = 'block';
        }

        // "Наличные/Карта" нужен, если хоть что-то оплачивается прямо сейчас —
        // либо наличная часть корзины, либо первый взнос по рассрочке.
        var downNow = creditTotal > 0 ? (Number(document.getElementById('down_payment').value) || 0) : 0;
        cashMethodBox.style.display = (cashTotal > 0 || downNow > 0) ? 'block' : 'none';

        updateMonthlyPreview(creditTotal);
    }

    // ---------- Поиск клиента ----------
    var clientSearch = document.getElementById('clientSearch');
    var clientResults = document.getElementById('clientResults');
    enhanceDropdown(clientSearch, clientResults);

    clientSearch.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault(); // не даём случайно отправить всю форму продажи
    });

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
                    div.innerHTML = '<div>' + esc(c.full_name) + '</div><div class="muted">' + esc(c.phone1) + '</div>';
                    div.addEventListener('click', function () {
                        onClientInput.cancel();
                        selectedClient = c;
                        document.getElementById('clientIdInput').value = c.id;
                        document.getElementById('selectedClient').innerHTML =
                            '<span class="badge success">' + esc(c.full_name) + '</span> <a href="#" id="clearClient">' + MSG.changeLink + '</a>';
                        document.getElementById('clearClient').addEventListener('click', function (e) {
                            e.preventDefault();
                            selectedClient = null;
                            document.getElementById('clientIdInput').value = '';
                            document.getElementById('selectedClient').innerHTML = '';
                        });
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

    // ---------- Рассрочка (поля показываются/скрываются из renderCart()) ----------
    document.getElementById('months').addEventListener('input', function () { renderCart(); });
    document.getElementById('down_payment').addEventListener('input', function () { renderCart(); });

    function updateMonthlyPreview(creditTotal) {
        if (!creditTotal) { document.getElementById('monthlyPreview').textContent = '—'; return; }
        var down = Number(document.getElementById('down_payment').value) || 0;
        var months = Math.max(1, Number(document.getElementById('months').value) || 1);
        var monthly = Math.max(0, Math.round((creditTotal - down) / months));
        document.getElementById('monthlyPreview').textContent = fmt(monthly);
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
            return;
        }
        document.getElementById('cartJsonInput').value = JSON.stringify(cart.map(function (i) {
            return { product_id: i.product_id, quantity: i.quantity, unit_price: i.unit_price, payment_method: i.payment_method };
        }));
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#productSearch') && !e.target.closest('#productResults')) productResults.style.display = 'none';
        if (!e.target.closest('#clientSearch') && !e.target.closest('#clientResults')) clientResults.style.display = 'none';
    });
})();
