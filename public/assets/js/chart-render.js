/**
 * Маленький сравнительный линейный график на чистом Canvas 2D — без
 * внешних библиотек. Раньше здесь был Chart.js с CDN (cdnjs.cloudflare.com),
 * который без интернета просто не загружался, и график не появлялся — та
 * же история, что была со штрихкодом. Делает ровно то, что нужно этой
 * странице: две линии (прибыль / новый долг) с точками, сеткой, подписями
 * по X и всплывающей подсказкой при наведении — не универсальная
 * библиотека, а прицельное решение под один график.
 */
(function (window, document) {
    'use strict';

    function renderComparisonChart(canvasId, initialData, opts) {
        var canvas = document.getElementById(canvasId);
        if (!canvas) { return null; }
        var ctx = canvas.getContext('2d');
        opts = opts || {};
        var colors = opts.colors || ['#6d2c5e', '#c17a3a'];
        var seriesNames = opts.seriesNames || ['A', 'B'];
        var formatValue = opts.formatValue || function (v) { return String(v); };

        var data = initialData;
        var dpr = window.devicePixelRatio || 1;
        var hover = null; // индекс точки под курсором

        function resize() {
            var rect = canvas.parentElement.getBoundingClientRect();
            canvas.width = Math.max(1, Math.round(rect.width * dpr));
            canvas.height = Math.max(1, Math.round(rect.height * dpr));
            canvas.style.width = rect.width + 'px';
            canvas.style.height = rect.height + 'px';
            draw();
        }

        function draw() {
            var w = canvas.width, h = canvas.height;
            ctx.clearRect(0, 0, w, h);
            if (!data || !data.labels || !data.labels.length) { return; }

            var padL = 46 * dpr, padR = 12 * dpr, padT = 14 * dpr, padB = 28 * dpr;
            var plotW = Math.max(1, w - padL - padR);
            var plotH = Math.max(1, h - padT - padB);

            var series = [data.profit || [], data.debt || []];
            var allValues = series[0].concat(series[1]).map(Number);
            var maxVal = Math.max.apply(null, allValues.concat([1]));
            var niceMax = maxVal <= 0 ? 1 : Math.ceil(maxVal * 1.15 / 5) * 5;

            var n = data.labels.length;
            var stepX = n > 1 ? plotW / (n - 1) : 0;

            // Сетка и подписи по Y (4 линии)
            ctx.strokeStyle = '#e7e2e0';
            ctx.fillStyle = '#9b93a0';
            ctx.font = (11 * dpr) + 'px sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            var ySteps = 4;
            for (var i = 0; i <= ySteps; i++) {
                var val = niceMax - (niceMax / ySteps) * i;
                var y = padT + (plotH / ySteps) * i;
                ctx.beginPath();
                ctx.moveTo(padL, y);
                ctx.lineTo(padL + plotW, y);
                ctx.lineWidth = dpr;
                ctx.stroke();
                ctx.fillText(formatValue(val, true), padL - 8 * dpr, y);
            }

            // Подписи по X — не более ~8 штук, чтобы не наезжали друг на друга
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            var labelEvery = Math.max(1, Math.ceil(n / 8));
            for (var li = 0; li < n; li += labelEvery) {
                var x = padL + stepX * li;
                ctx.fillText(String(data.labels[li]), x, padT + plotH + 8 * dpr);
            }

            function pointXY(seriesIdx, idx) {
                var v = Number(series[seriesIdx][idx] || 0);
                var x = padL + stepX * idx;
                var y = padT + plotH - (v / niceMax) * plotH;
                return [x, y];
            }

            // Линии
            for (var s = 0; s < series.length; s++) {
                ctx.strokeStyle = colors[s];
                ctx.lineWidth = 2 * dpr;
                ctx.beginPath();
                for (var p = 0; p < n; p++) {
                    var xy = pointXY(s, p);
                    if (p === 0) { ctx.moveTo(xy[0], xy[1]); } else { ctx.lineTo(xy[0], xy[1]); }
                }
                ctx.stroke();

                // Точки
                ctx.fillStyle = colors[s];
                for (var p2 = 0; p2 < n; p2++) {
                    var xy2 = pointXY(s, p2);
                    ctx.beginPath();
                    ctx.arc(xy2[0], xy2[1], (p2 === hover ? 4 : 2.5) * dpr, 0, Math.PI * 2);
                    ctx.fill();
                }
            }

            // Вертикальная линия + подсказка под курсором
            if (hover !== null && hover >= 0 && hover < n) {
                var hx = padL + stepX * hover;
                ctx.strokeStyle = '#c9c2bf';
                ctx.lineWidth = dpr;
                ctx.setLineDash([3 * dpr, 3 * dpr]);
                ctx.beginPath();
                ctx.moveTo(hx, padT);
                ctx.lineTo(hx, padT + plotH);
                ctx.stroke();
                ctx.setLineDash([]);

                var lines = [String(data.labels[hover])];
                for (var s2 = 0; s2 < series.length; s2++) {
                    lines.push(seriesNames[s2] + ': ' + formatValue(series[s2][hover]));
                }
                drawTooltip(hx, padT, lines);
            }
        }

        function drawTooltip(x, y, lines) {
            ctx.font = (11.5 * dpr) + 'px sans-serif';
            var paddingX = 8 * dpr, paddingY = 6 * dpr, lineH = 15 * dpr;
            var textW = 0;
            for (var i = 0; i < lines.length; i++) {
                textW = Math.max(textW, ctx.measureText(lines[i]).width);
            }
            var boxW = textW + paddingX * 2;
            var boxH = lines.length * lineH + paddingY * 2;
            var boxX = Math.min(Math.max(x - boxW / 2, 2 * dpr), canvas.width - boxW - 2 * dpr);
            var boxY = y;

            ctx.fillStyle = 'rgba(36,20,34,0.92)';
            if (ctx.roundRect) {
                ctx.beginPath();
                ctx.roundRect(boxX, boxY, boxW, boxH, 6 * dpr);
                ctx.fill();
            } else {
                ctx.fillRect(boxX, boxY, boxW, boxH);
            }

            ctx.fillStyle = '#ffffff';
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            for (var j = 0; j < lines.length; j++) {
                ctx.fillText(lines[j], boxX + paddingX, boxY + paddingY + j * lineH);
            }
        }

        function nearestIndex(clientX) {
            var rect = canvas.getBoundingClientRect();
            var x = (clientX - rect.left) * dpr;
            var padL = 46 * dpr, padR = 12 * dpr;
            var plotW = Math.max(1, canvas.width - padL - padR);
            var n = data.labels.length;
            if (n < 2) { return 0; }
            var stepX = plotW / (n - 1);
            var idx = Math.round((x - padL) / stepX);
            return Math.max(0, Math.min(n - 1, idx));
        }

        canvas.addEventListener('mousemove', function (e) {
            hover = nearestIndex(e.clientX);
            draw();
        });
        canvas.addEventListener('mouseleave', function () {
            hover = null;
            draw();
        });

        window.addEventListener('resize', resize);
        resize();

        return {
            update: function (newData) {
                data = newData;
                draw();
            }
        };
    }

    window.renderComparisonChart = renderComparisonChart;
})(window, document);
