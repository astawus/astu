(function () {
    'use strict';

    const STORAGE_KEY = 'iems.theme';
    const DARK_THEME_COLOR = '#0e1621';
    const LIGHT_THEME_COLOR = '#0f2b46';
    const CHART_COLOR_TOKENS = {
        '#2f6fed': 'primary',
        '#8fb8ff': 'primary',
        '#198754': 'success',
        '#8fe0b5': 'success',
        '#dc3545': 'danger',
        '#ffb3ae': 'danger',
        '#f59f00': 'warning',
        '#ffc107': 'warning',
        '#ffd58a': 'warning',
        '#6f42c1': 'purple',
        '#cdb6ff': 'purple',
        '#94a3b8': 'mutedLine',
        '#475569': 'mutedLine',
        'rgba(47,111,237,.12)': 'softPrimary',
        'rgba(47,111,237,0.1)': 'softPrimary',
        'rgba(143,184,255,.16)': 'softPrimary',
        'rgba(25,135,84,.12)': 'softSuccess',
        'rgba(143,224,181,.16)': 'softSuccess',
        'rgba(220,53,69,.12)': 'softDanger',
        'rgba(255,179,174,.16)': 'softDanger',
        'rgba(245,159,0,.15)': 'softWarning',
        'rgba(245,159,0,0.15)': 'softWarning',
        'rgba(255,193,7,.12)': 'softWarning',
        'rgba(255,213,138,.16)': 'softWarning',
        'rgba(47,111,237,.7)': 'fillPrimary',
        'rgba(143,184,255,.7)': 'fillPrimary',
        'rgba(25,135,84,.7)': 'fillSuccess',
        'rgba(143,224,181,.7)': 'fillSuccess',
        'rgba(220,53,69,.7)': 'fillDanger',
        'rgba(255,179,174,.7)': 'fillDanger',
        'rgba(255,193,7,.7)': 'fillWarning',
        'rgba(255,193,7,.75)': 'fillWarning',
        'rgba(255,213,138,.75)': 'fillWarning',
        'rgba(111,66,193,.7)': 'fillPurple',
        'rgba(205,182,255,.7)': 'fillPurple'
    };
    const root = document.documentElement;

    function normalizeTheme(value) {
        return value === 'dark' || value === 'light' ? value : null;
    }

    function storedTheme() {
        try {
            return normalizeTheme(window.localStorage.getItem(STORAGE_KEY));
        } catch (error) {
            return null;
        }
    }

    function systemTheme() {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            return 'dark';
        }

        return 'light';
    }

    function resolvedTheme() {
        return storedTheme() || systemTheme();
    }

    function cssColor(variable, fallback) {
        const value = window.getComputedStyle(root).getPropertyValue(variable).trim();

        return value || fallback;
    }

    function chartPalette() {
        return {
            text: cssColor('--iems-text', '#1f2d3d'),
            muted: cssColor('--iems-muted', '#566375'),
            heading: cssColor('--iems-heading', '#0f2b46'),
            grid: cssColor('--iems-chart-grid', 'rgba(31, 45, 61, .12)'),
            primary: cssColor('--iems-chart-primary', '#2f6fed'),
            success: cssColor('--iems-chart-success', '#198754'),
            danger: cssColor('--iems-chart-danger', '#dc3545'),
            warning: cssColor('--iems-chart-warning', '#f59f00'),
            purple: cssColor('--iems-chart-purple', '#6f42c1'),
            mutedLine: cssColor('--iems-chart-muted', '#475569'),
            softPrimary: cssColor('--iems-chart-primary-soft', 'rgba(47, 111, 237, .12)'),
            softSuccess: cssColor('--iems-chart-success-soft', 'rgba(25, 135, 84, .12)'),
            softDanger: cssColor('--iems-chart-danger-soft', 'rgba(220, 53, 69, .12)'),
            softWarning: cssColor('--iems-chart-warning-soft', 'rgba(245, 159, 0, .15)'),
            fillPrimary: cssColor('--iems-chart-primary-fill', 'rgba(47, 111, 237, .7)'),
            fillSuccess: cssColor('--iems-chart-success-fill', 'rgba(25, 135, 84, .7)'),
            fillDanger: cssColor('--iems-chart-danger-fill', 'rgba(220, 53, 69, .7)'),
            fillWarning: cssColor('--iems-chart-warning-fill', 'rgba(255, 193, 7, .75)'),
            fillPurple: cssColor('--iems-chart-purple-fill', 'rgba(111, 66, 193, .7)'),
            fillNeutral: cssColor('--iems-chart-neutral-fill', 'rgba(255, 193, 7, .75)')
        };
    }

    function chartColor(name) {
        const palette = chartPalette();

        return Object.prototype.hasOwnProperty.call(palette, name) ? palette[name] : palette.primary;
    }

    function themedChartColor(value, palette) {
        if (typeof value !== 'string') {
            return value;
        }

        const token = CHART_COLOR_TOKENS[value.toLowerCase().replace(/\s+/g, '')];

        return token && Object.prototype.hasOwnProperty.call(palette, token) ? palette[token] : value;
    }

    function applyChartDefaults() {
        const Chart = window.Chart;

        if (!Chart || !Chart.defaults) {
            return;
        }

        const palette = chartPalette();

        Chart.defaults.color = palette.text;
        Chart.defaults.borderColor = palette.grid;

        if (Chart.defaults.scale && typeof Chart.defaults.scale === 'object') {
            if (!Chart.defaults.scale.grid || typeof Chart.defaults.scale.grid !== 'object') {
                Chart.defaults.scale.grid = {};
            }
            if (!Chart.defaults.scale.ticks || typeof Chart.defaults.scale.ticks !== 'object') {
                Chart.defaults.scale.ticks = {};
            }
            if (!Chart.defaults.scale.title || typeof Chart.defaults.scale.title !== 'object') {
                Chart.defaults.scale.title = {};
            }

            Chart.defaults.scale.grid.color = palette.grid;
            Chart.defaults.scale.ticks.color = palette.muted;
            Chart.defaults.scale.title.color = palette.text;
        }

        if (Chart.defaults.plugins) {
            if (Chart.defaults.plugins.legend && Chart.defaults.plugins.legend.labels) {
                Chart.defaults.plugins.legend.labels.color = palette.text;
            }

            if (Chart.defaults.plugins.title) {
                Chart.defaults.plugins.title.color = palette.text;
            }
        }
    }

    function refreshCharts() {
        const Chart = window.Chart;

        if (!Chart) {
            return;
        }

        applyChartDefaults();

        if (!Chart.instances) {
            return;
        }

        const palette = chartPalette();

        Object.keys(Chart.instances).forEach(function (id) {
            const chart = Chart.instances[id];

            if (!chart || !chart.options) {
                return;
            }

            chart.options.color = palette.text;
            chart.options.borderColor = palette.grid;

            if (chart.data && Array.isArray(chart.data.datasets)) {
                chart.data.datasets.forEach(function (dataset) {
                    if (!dataset || typeof dataset !== 'object') {
                        return;
                    }

                    if (typeof dataset.backgroundColor === 'string') {
                        dataset.backgroundColor = themedChartColor(dataset.backgroundColor, palette);
                    }

                    if (typeof dataset.borderColor === 'string') {
                        dataset.borderColor = themedChartColor(dataset.borderColor, palette);
                    }
                });
            }

            if (chart.options.scales) {
                Object.keys(chart.options.scales).forEach(function (scaleId) {
                    const scale = chart.options.scales[scaleId];

                    if (!scale) {
                        return;
                    }

                    if (!scale.ticks || typeof scale.ticks !== 'object') {
                        scale.ticks = {};
                    }
                    scale.ticks.color = palette.muted;

                    if (!scale.grid || typeof scale.grid !== 'object') {
                        scale.grid = {};
                    }
                    scale.grid.color = palette.grid;

                    if (!scale.title || typeof scale.title !== 'object') {
                        scale.title = {};
                    }
                    scale.title.color = palette.text;
                });
            }

            if (
                chart.options.plugins
                && chart.options.plugins.legend
                && chart.options.plugins.legend.labels
            ) {
                chart.options.plugins.legend.labels.color = palette.text;
            }

            if (chart.options.plugins && chart.options.plugins.title) {
                chart.options.plugins.title.color = palette.text;
            }

            if (typeof chart.update === 'function') {
                chart.update('none');
            }
        });
    }

    function syncControls(theme) {
        const nextLabel = theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme';
        const iconClass = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';

        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.setAttribute('aria-label', nextLabel);
            button.setAttribute('title', nextLabel);

            const icon = button.querySelector('[data-theme-icon]') || button.querySelector('i');

            if (icon) {
                icon.className = iconClass;
            }
        });
    }

    function syncMeta(theme) {
        const color = theme === 'dark' ? DARK_THEME_COLOR : LIGHT_THEME_COLOR;

        document.querySelectorAll('meta[name="theme-color"]').forEach(function (meta) {
            meta.setAttribute('content', color);
        });
    }

    function applyTheme(theme, persist) {
        const current = normalizeTheme(theme) || 'light';

        root.setAttribute('data-bs-theme', current);

        if (persist) {
            try {
                window.localStorage.setItem(STORAGE_KEY, current);
            } catch (error) {
                // The selected theme still applies for this page when storage is unavailable.
            }
        }

        syncControls(current);
        syncMeta(current);
        refreshCharts();
        document.dispatchEvent(new CustomEvent('iems:themechange', { detail: { theme: current } }));
    }

    function toggleTheme() {
        applyTheme(root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark', true);
    }

    function initTheme() {
        const current = normalizeTheme(root.getAttribute('data-bs-theme')) || resolvedTheme();

        applyTheme(current, false);
    }

    // Set the theme before stylesheets paint so there is no flash of the wrong theme.
    root.setAttribute('data-bs-theme', resolvedTheme());

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;

        if (target && target.closest('[data-theme-toggle]')) {
            event.preventDefault();
            toggleTheme();
        }
    });

    if (window.matchMedia) {
        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const onSystemChange = function (event) {
            if (!storedTheme()) {
                applyTheme(event.matches ? 'dark' : 'light', false);
            }
        };

        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', onSystemChange);
        } else if (typeof mediaQuery.addListener === 'function') {
            mediaQuery.addListener(onSystemChange);
        }
    }

    window.addEventListener('storage', function (event) {
        if (event.key === STORAGE_KEY) {
            const next = normalizeTheme(event.newValue) || systemTheme();

            applyTheme(next, false);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTheme);
    } else {
        initTheme();
    }

    window.IemsTheme = {
        storageKey: STORAGE_KEY,
        get: function () {
            return root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
        },
        set: function (theme) {
            applyTheme(theme, true);
        },
        toggle: toggleTheme,
        chartPalette: chartPalette,
        chartColor: chartColor,
        configureCharts: applyChartDefaults,
        refreshCharts: refreshCharts
    };
})();
