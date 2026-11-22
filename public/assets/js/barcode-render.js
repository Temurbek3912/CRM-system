/**
 * Локальный рендерер штрихкода EAN-13 — без внешних библиотек и без
 * интернета. Раньше здесь подключался JsBarcode с внешнего CDN
 * (cdnjs.cloudflare.com) — на компьютере без интернета (а программа
 * задумана как полностью локальная) этот скрипт просто не загружался,
 * и штрихкод не появлялся вообще. Эта реализация ничего не скачивает.
 *
 * Стандарт GS1 EAN-13: 95 модулей (start-guard 3 + 6 цифр слева по 7 бит
 * (L- или G-код по таблице чётности первой цифры) + center-guard 5 +
 * 6 цифр справа по 7 бит (R-код) + end-guard 3).
 *
 * window.JsBarcode(selector, code, opts) — функция-обёртка с тем же
 * именем и тем же порядком аргументов, что и у библиотеки JsBarcode,
 * которую она заменяет — так в самих страницах менять пришлось только
 * ссылку на скрипт, остальной код работает как прежде.
 */
(function (window, document) {
    'use strict';

    var L_CODE = {
        '0': '0001101', '1': '0011001', '2': '0010011', '3': '0111101', '4': '0100011',
        '5': '0110001', '6': '0101111', '7': '0111011', '8': '0110111', '9': '0001011'
    };
    var G_CODE = {
        '0': '0100111', '1': '0110011', '2': '0011011', '3': '0100001', '4': '0011101',
        '5': '0111001', '6': '0000101', '7': '0010001', '8': '0001001', '9': '0010111'
    };
    var R_CODE = {
        '0': '1110010', '1': '1100110', '2': '1101100', '3': '1000010', '4': '1011100',
        '5': '1001110', '6': '1010000', '7': '1000100', '8': '1001000', '9': '1110100'
    };
    // Какую комбинацию L/G использовать для 6 цифр слева, по первой цифре кода.
    var FIRST_DIGIT_PARITY = {
        '0': 'LLLLLL', '1': 'LLGLGG', '2': 'LLGGLG', '3': 'LLGGGL', '4': 'LGLLGG',
        '5': 'LGGLLG', '6': 'LGGGLL', '7': 'LGLGLG', '8': 'LGLGGL', '9': 'LGGLGL'
    };

    var SVG_NS = 'http://www.w3.org/2000/svg';

    function resolveTarget(target) {
        if (typeof target !== 'string') {
            return target || null;
        }
        var bySelector = document.querySelector(target);
        if (bySelector) { return bySelector; }
        return document.getElementById(target.replace(/^#/, ''));
    }

    function renderInvalid(svg, rawCode) {
        svg.innerHTML = '';
        svg.setAttribute('viewBox', '0 0 220 28');
        svg.setAttribute('width', 220);
        svg.setAttribute('height', 28);
        var text = document.createElementNS(SVG_NS, 'text');
        text.setAttribute('x', 4);
        text.setAttribute('y', 19);
        text.setAttribute('font-size', 13);
        text.setAttribute('font-family', 'monospace');
        // Код с бирки не EAN-13 (этап 7.6): штрихи у товара уже есть на бирке — печатаем сам код цифрами.
        // Свои штрихи для таких кодов (Code 128) — пункт 7.11 «Наклейки».
        text.setAttribute('fill', rawCode ? '#000000' : '#b5502c');
        text.textContent = rawCode ? String(rawCode) : '—';
        svg.appendChild(text);
    }

    /**
     * @param {string|Element} target  CSS-селектор ('#id') или сам SVG-элемент
     * @param {string} rawCode         13-значный код EAN-13
     * @param {object} [opts]
     *   width        — ширина одного модуля штриха, px (по умолчанию 2)
     *   height       — высота штрихов, px (по умолчанию 60)
     *   fontSize     — размер подписи с цифрами, px (по умолчанию 13)
     *   margin       — отступ слева/справа, px (по умолчанию 6)
     *   displayValue — показывать ли цифры под штрихами (по умолчанию true)
     */
    function renderBarcode(target, rawCode, opts) {
        opts = opts || {};
        var svg = resolveTarget(target);
        if (!svg) { return; }

        var width = opts.width || 2;
        var height = opts.height || 60;
        var fontSize = opts.fontSize || 13;
        var margin = opts.margin != null ? opts.margin : 6;
        var displayValue = opts.displayValue !== false;

        var code = String(rawCode || '').replace(/\D/g, '');
        if (code.length !== 13) {
            renderInvalid(svg, rawCode);
            return;
        }

        var first = code.charAt(0);
        var parity = FIRST_DIGIT_PARITY[first];
        var left = code.slice(1, 7);
        var right = code.slice(7, 13);

        var bits = '101'; // start guard
        for (var i = 0; i < 6; i++) {
            var d = left.charAt(i);
            bits += (parity.charAt(i) === 'L' ? L_CODE[d] : G_CODE[d]);
        }
        bits += '01010'; // center guard
        for (var j = 0; j < 6; j++) {
            bits += R_CODE[right.charAt(j)];
        }
        bits += '101'; // end guard
        // bits.length === 95 всегда для корректного 13-значного кода —
        // это стандартная полная ширина EAN-13 в модулях.

        var barsHeight = height;
        var textHeight = displayValue ? (fontSize + 6) : 0;
        var svgWidth = bits.length * width + margin * 2;
        var svgHeight = barsHeight + textHeight;

        svg.innerHTML = '';
        svg.setAttribute('viewBox', '0 0 ' + svgWidth + ' ' + svgHeight);
        svg.setAttribute('width', svgWidth);
        svg.setAttribute('height', svgHeight);

        var bg = document.createElementNS(SVG_NS, 'rect');
        bg.setAttribute('x', 0);
        bg.setAttribute('y', 0);
        bg.setAttribute('width', svgWidth);
        bg.setAttribute('height', svgHeight);
        bg.setAttribute('fill', '#ffffff');
        svg.appendChild(bg);

        var centerStart = 3 + 42;       // после start guard + 6 левых цифр
        var centerEnd = centerStart + 5; // длина center guard
        var endStart = bits.length - 3;

        var x = margin;
        for (var k = 0; k < bits.length; k++) {
            if (bits.charAt(k) === '1') {
                var isGuard = (k < 3) || (k >= centerStart && k < centerEnd) || (k >= endStart);
                var rect = document.createElementNS(SVG_NS, 'rect');
                rect.setAttribute('x', x);
                rect.setAttribute('y', 0);
                rect.setAttribute('width', width);
                rect.setAttribute('height', barsHeight + (isGuard && displayValue ? 6 : 0));
                rect.setAttribute('fill', '#000000');
                svg.appendChild(rect);
            }
            x += width;
        }

        if (displayValue) {
            var text = document.createElementNS(SVG_NS, 'text');
            text.setAttribute('x', svgWidth / 2);
            text.setAttribute('y', barsHeight + fontSize);
            text.setAttribute('text-anchor', 'middle');
            text.setAttribute('font-size', fontSize);
            text.setAttribute('font-family', 'monospace');
            text.setAttribute('fill', '#000000');
            text.textContent = first + ' ' + left + ' ' + right;
            svg.appendChild(text);
        }
    }

    // Имя и порядок аргументов совпадают с библиотекой JsBarcode специально —
    // страницы вызывают JsBarcode(selector, code, opts) как раньше, менять
    // там ничего не пришлось, кроме <script src="...">.
    window.JsBarcode = renderBarcode;
    window.renderBarcode = renderBarcode;
})(window, document);
