/**
 * Theme + helpers Chart.js per dashboard HostIQ (stile hub).
 * Richiede Chart.js già caricato.
 */
(function (global) {
    'use strict';

    function cssVar(name, fallback) {
        try {
            var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            return v || fallback;
        } catch (e) {
            return fallback;
        }
    }

    function applyChartTheme() {
        var tick = cssVar('--ink', '#1a1f1c');
        var muted = cssVar('--muted', '#5a635e');
        var grid = cssVar('--line', 'rgba(26, 31, 28, 0.12)');
        var card = '#ffffff';
        if (typeof Chart !== 'undefined') {
            Chart.defaults.font.family = "'Segoe UI', system-ui, sans-serif";
            Chart.defaults.plugins.legend.labels.color = tick;
            Chart.defaults.plugins.tooltip.backgroundColor = 'rgba(26, 31, 28, 0.92)';
            Chart.defaults.plugins.tooltip.titleColor = '#f4f7f5';
            Chart.defaults.plugins.tooltip.bodyColor = '#f4f7f5';
            Chart.defaults.color = tick;
        }
        return { tick: tick, muted: muted, grid: grid, card: card };
    }

    var PALETTE = [
        'rgba(82,174,50,0.85)',
        'rgba(14,165,233,0.85)',
        'rgba(217,119,6,0.85)',
        'rgba(20,184,166,0.85)',
        'rgba(239,68,68,0.85)',
        'rgba(84,88,87,0.75)',
        'rgba(124,58,237,0.55)',
        'rgba(16,185,129,0.85)',
        'rgba(251,146,60,0.85)',
        'rgba(99,102,241,0.7)'
    ];

    function eurosFromCents(cents) {
        var n = (Number(cents) || 0) / 100;
        return n.toLocaleString('it-IT', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    /**
     * @param {string} canvasId
     * @param {'doughnut'|'bar'|'line'} type
     * @param {{labels:string[],values:number[]}} data
     * @param {object} [opts]
     */
    function render(canvasId, type, data, opts) {
        opts = opts || {};
        var el = document.getElementById(canvasId);
        if (!el || typeof Chart === 'undefined') {
            return null;
        }
        var theme = applyChartTheme();
        var labels = data.labels || [];
        var values = (data.values || []).map(function (v) { return Number(v) || 0; });
        if (!labels.length) {
            labels = ['Nessun dato'];
            values = [0];
        }

        var dataset = {
            data: values,
            backgroundColor: opts.colors || PALETTE.slice(0, Math.max(values.length, 1)),
            borderRadius: type === 'doughnut' ? 0 : 8,
            borderSkipped: false,
            borderWidth: type === 'doughnut' ? 2 : 0,
            borderColor: type === 'doughnut' ? theme.card : undefined,
            hoverOffset: type === 'doughnut' ? 8 : undefined,
            tension: type === 'line' ? 0.35 : undefined,
            fill: type === 'line' ? (opts.fill !== false) : undefined,
            pointRadius: type === 'line' ? 3 : undefined,
            pointHoverRadius: type === 'line' ? 5 : undefined
        };
        if (type === 'line') {
            dataset.borderColor = opts.lineColor || 'rgba(82,174,50,0.95)';
            dataset.backgroundColor = opts.areaColor || 'rgba(82,174,50,0.18)';
            dataset.borderWidth = 2;
        }

        var options = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: opts.legend !== false && type === 'doughnut',
                    position: 'bottom',
                    labels: { boxWidth: 10, font: { size: 10 }, color: theme.tick }
                },
                tooltip: {
                    callbacks: opts.money
                        ? {
                            label: function (ctx) {
                                var v = ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed;
                                return ' ' + eurosFromCents(v) + ' €';
                            }
                        }
                        : undefined
                }
            }
        };

        if (type === 'doughnut') {
            options.cutout = opts.cutout || '65%';
        }

        if (type === 'bar' || type === 'line') {
            var horizontal = !!opts.horizontal;
            if (horizontal) {
                options.indexAxis = 'y';
            }
            var moneyTick = function (v) { return eurosFromCents(v); };
            var xTicks = {
                color: theme.tick,
                font: { weight: '600', size: 11 },
                maxRotation: horizontal ? 0 : 45,
                autoSkip: false
            };
            var yTicks = {
                color: theme.tick,
                font: { weight: '600', size: 11 }
            };
            if (opts.stepSize) {
                yTicks.stepSize = opts.stepSize;
            }
            // Valori in centesimi: euro sull'asse dei numeri, etichette di categoria intatte.
            if (opts.money && horizontal) {
                xTicks.callback = moneyTick;
            } else if (opts.money) {
                yTicks.callback = moneyTick;
            }
            options.scales = {
                x: {
                    grid: { color: horizontal ? theme.grid : 'transparent', display: !!horizontal },
                    ticks: xTicks
                },
                y: {
                    grid: { color: horizontal ? 'transparent' : theme.grid, display: !horizontal },
                    ticks: yTicks,
                    beginAtZero: true
                }
            };
            if (opts.legend === false || type !== 'doughnut') {
                options.plugins.legend = { display: false };
            }
        }

        return new Chart(el.getContext('2d'), {
            type: type,
            data: { labels: labels, datasets: [dataset] },
            options: options
        });
    }

    global.hqCharts = {
        theme: applyChartTheme,
        palette: PALETTE,
        render: render,
        eurosFromCents: eurosFromCents
    };
})(window);
