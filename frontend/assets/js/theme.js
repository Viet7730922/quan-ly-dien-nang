(() => {
    const storageKey = 'campus-energy-theme-v1';
    const root = document.documentElement;
    const styles = getComputedStyle(document.documentElement);
    const tokens = {
        background: 'bg',
        panel: 'panel',
        border: 'border',
        text: 'text',
        muted: 'muted',
        energy: 'energy',
        telemetry: 'telemetry',
        warning: 'warning',
        critical: 'critical'
    };
    const slateColors = Object.freeze(Object.fromEntries(
        Object.entries(tokens).map(([name, token]) => [name, styles.getPropertyValue(`--app-${token}`).trim()])
    ));
    const lightColors = Object.freeze({
        background: '#F3F4F6', panel: '#FFFFFF', border: '#D1D5DB', text: '#111827',
        muted: '#4B5563', energy: '#047857', telemetry: '#0E7490', warning: '#B45309', critical: '#B91C1C'
    });
    const defaults = lightColors;
    const presets = Object.freeze({
        slate: Object.freeze({name: 'Slate & Emerald', colors: slateColors}),
        graphite: Object.freeze({name: 'Graphite & Cyan', colors: Object.freeze({
            background: '#09090B', panel: '#18181B', border: '#3F3F46', text: '#FAFAFA',
            muted: '#A1A1AA', energy: '#22C55E', telemetry: '#22D3EE', warning: '#FBBF24', critical: '#F87171'
        })}),
        light: Object.freeze({name: 'Industrial Light', colors: lightColors})
    });
    let currentColors = {...defaults};
    let storageAvailable = true;
    const colors = {};
    const three = {};
    Object.keys(tokens).forEach((name) => {
        Object.defineProperty(colors, name, {enumerable: true, get: () => currentColors[name]});
        Object.defineProperty(three, name, {enumerable: true, get: () => Number.parseInt(currentColors[name].slice(1), 16)});
    });
    Object.freeze(colors);
    Object.freeze(three);

    const isValidColor = (value) => typeof value === 'string' && /^#[\da-f]{6}$/i.test(value);
    const rgb = (color) => {
        const hex = Number.parseInt(color.slice(1), 16);
        return [(hex >> 16) & 255, (hex >> 8) & 255, hex & 255];
    };
    const withAlpha = (color, alpha) => {
        return `rgba(${rgb(color).join(', ')}, ${alpha})`;
    };
    const luminance = (color) => {
        const channels = rgb(color).map((value) => {
            const channel = value / 255;
            return channel <= .04045 ? channel / 12.92 : ((channel + .055) / 1.055) ** 2.4;
        });
        return channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
    };
    const contrast = (first, second) => {
        const values = [luminance(first), luminance(second)].sort((a, b) => b - a);
        return (values[0] + .05) / (values[1] + .05);
    };
    const foreground = (color) => contrast(color, '#0B0F17') >= contrast(color, '#F9FAFB') ? '#0B0F17' : '#F9FAFB';
    const distributionColors = () => [
        colors.energy, colors.telemetry,
        withAlpha(colors.energy, .8), withAlpha(colors.telemetry, .8),
        withAlpha(colors.energy, .6), withAlpha(colors.telemetry, .6),
        withAlpha(colors.energy, .4), withAlpha(colors.telemetry, .4)
    ];
    const updateCharts = () => {
        const Chart = window.Chart;
        if (!Chart) return;
        const tooltip = {
            backgroundColor: colors.panel, titleColor: colors.text, bodyColor: colors.text,
            borderColor: colors.border, borderWidth: 1
        };
        Chart.defaults.color = colors.muted;
        Chart.defaults.borderColor = colors.border;
        Object.assign(Chart.defaults.plugins.tooltip, tooltip);
        Object.values(Chart.instances || {}).forEach((chart) => {
            chart.options.color = colors.muted;
            if (chart.options.plugins?.legend?.labels) chart.options.plugins.legend.labels.color = colors.muted;
            if (chart.options.plugins?.tooltip !== false) {
                chart.options.plugins ??= {};
                chart.options.plugins.tooltip ??= {};
                Object.assign(chart.options.plugins.tooltip, tooltip);
            }
            Object.entries(chart.options.scales || {}).forEach(([name, scale]) => {
                if (scale.ticks) scale.ticks.color = name === 'energy' ? colors.energy : colors.muted;
                if (scale.grid) scale.grid.color = colors.border;
                if (scale.border) scale.border.color = colors.border;
            });
            chart.data.datasets.forEach((dataset) => {
                if (dataset.themeRole === 'distribution') {
                    dataset.backgroundColor = distributionColors();
                    dataset.borderColor = colors.panel;
                } else if (Object.hasOwn(tokens, dataset.themeRole)) {
                    dataset.borderColor = colors[dataset.themeRole];
                    dataset.backgroundColor = withAlpha(colors[dataset.themeRole], dataset.themeFillOpacity ?? .1);
                }
            });
            chart.update('none');
        });
    };
    const sanitize = (palette) => Object.fromEntries(Object.keys(tokens)
        .filter((name) => isValidColor(palette?.[name]))
        .map((name) => [name, palette[name].toUpperCase()]));
    const readStored = (value) => {
        try { return {...defaults, ...sanitize(JSON.parse(value))}; }
        catch { return {...defaults}; }
    };
    const apply = (palette, {persist = true} = {}) => {
        currentColors = {...currentColors, ...sanitize(palette)};
        Object.entries(tokens).forEach(([name, token]) => root.style.setProperty(`--app-${token}`, colors[name]));
        const bootstrapTokens = {
            'body-bg': 'background', 'body-color': 'text', primary: 'energy', success: 'energy',
            info: 'telemetry', warning: 'warning', danger: 'critical', secondary: 'muted',
            light: 'text', dark: 'panel', 'link-color': 'telemetry', 'link-hover-color': 'text', 'emphasis-color': 'text'
        };
        Object.entries(bootstrapTokens).forEach(([token, name]) => root.style.setProperty(`--bs-${token}-rgb`, rgb(colors[name]).join(', ')));
        ['energy', 'telemetry', 'warning', 'critical'].forEach((name) => root.style.setProperty(`--app-on-${name}`, foreground(colors[name])));
        const svgImage = (content) => `url("data:image/svg+xml,${encodeURIComponent(content)}")`;
        root.style.setProperty('--app-select-arrow', svgImage(`<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16"><path fill="none" stroke="${colors.muted}" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m2 5 6 6 6-6"/></svg>`));
        root.style.setProperty('--app-navigation-icon', svgImage(`<svg xmlns="http://www.w3.org/2000/svg" width="30" height="30" viewBox="0 0 30 30"><path stroke="${colors.muted}" stroke-linecap="round" stroke-width="2" d="M4 7h22M4 15h22M4 23h22"/></svg>`));
        root.dataset.bsTheme = luminance(colors.background) > .179 ? 'light' : 'dark';
        root.style.colorScheme = root.dataset.bsTheme;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', colors.background);
        if (persist) {
            try { window.localStorage.setItem(storageKey, JSON.stringify(currentColors)); storageAvailable = true; }
            catch { storageAvailable = false; }
        }
        updateCharts();
        window.dispatchEvent(new CustomEvent('energythemechange', {detail: {...currentColors}}));
        return storageAvailable;
    };

    window.energyTheme = Object.freeze({
        colors, three, defaults, presets, withAlpha, contrast, isValidColor, distributionColors, updateCharts, apply,
        reset: () => apply(defaults),
        get storageAvailable() { return storageAvailable; }
    });
    try { apply(readStored(window.localStorage.getItem(storageKey)), {persist: false}); }
    catch { storageAvailable = false; apply(defaults, {persist: false}); }
    window.addEventListener('storage', (event) => {
        if (event.key !== storageKey && event.key !== null) return;
        let localStorage;
        try { localStorage = window.localStorage; }
        catch { return; }
        if (event.storageArea === localStorage) apply(readStored(event.newValue), {persist: false});
    });
    document.addEventListener('DOMContentLoaded', updateCharts);
})();
