const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../frontend/assets/js/theme.js'), 'utf8');
const css = fs.readFileSync(path.join(__dirname, '../frontend/assets/css/app.css'), 'utf8');
const cssDefaults = Object.fromEntries([...css.matchAll(/(--app-[\w-]+):\s*(#[\da-f]{6});/gi)]
    .map((match) => [match[1], match[2]]));
const storageKey = 'campus-energy-theme-v1';

function loadTheme({storage = new Map(), readBlocked = false, writeBlocked = false} = {}) {
    const properties = new Map();
    const listeners = new Map();
    const documentListeners = new Map();
    const events = [];
    const writes = [];
    const root = {style: {setProperty: (name, value) => properties.set(name, value)}, dataset: {}};
    const meta = {setAttribute(name, value) { this[name] = value; }};
    const localStorage = {
        getItem(key) { if (readBlocked) throw new Error('Storage blocked'); return storage.get(key) ?? null; },
        setItem(key, value) { if (writeBlocked) throw new Error('Storage full'); storage.set(key, value); writes.push(key); }
    };
    const window = {
        localStorage,
        addEventListener(name, callback) { const callbacks = listeners.get(name) || []; callbacks.push(callback); listeners.set(name, callbacks); },
        dispatchEvent(event) { events.push(event); (listeners.get(event.type) || []).forEach((callback) => callback(event)); }
    };
    const document = {
        documentElement: root,
        querySelector: () => meta,
        addEventListener: (name, callback) => documentListeners.set(name, callback)
    };
    class CustomEvent { constructor(type, options) { this.type = type; this.detail = options.detail; } }
    vm.runInNewContext(source, {window, document, CustomEvent,
        getComputedStyle: () => ({getPropertyValue: (name) => cssDefaults[name] || ''})});
    return {theme: window.energyTheme, window, root, properties, meta, events, writes, storage, documentListeners};
}

test('an edit persists across navigation and a reload, with stable color references for consumers', () => {
    const first = loadTheme();
    const colors = first.theme.colors;
    const meshColors = first.theme.three;
    first.theme.apply({energy: '#aabbcc', telemetry: '#123456', background: '#010203'});
    assert.equal(colors.energy, '#AABBCC');
    assert.equal(meshColors.energy, 0xAABBCC);
    assert.equal(first.properties.get('--bs-success-rgb'), '170, 187, 204');
    assert.equal(first.meta.content, '#010203');
    const nextPage = loadTheme({storage: first.storage});
    assert.equal(nextPage.theme.colors.energy, '#AABBCC');
    assert.equal(nextPage.theme.colors.background, '#010203');
    assert.equal(nextPage.writes.length, 0, 'Loading preferences must not overwrite them');
});

test('malformed stored preferences and unsafe values preserve usable default colors', () => {
    for (const saved of ['{broken', 'null', '[]', '"string"']) {
        const app = loadTheme({storage: new Map([[storageKey, saved]])});
        assert.equal(app.theme.colors.background, '#0B0F17');
    }
    const app = loadTheme({storage: new Map([[storageKey, JSON.stringify({energy: '#abcdef', text: 'red'})]])});
    app.theme.apply({background: 'url(javascript:bad)', telemetry: '#fff', critical: null, unknown: '#FFFFFF'});
    assert.equal(app.theme.colors.energy, '#ABCDEF');
    assert.equal(app.theme.colors.text, '#F9FAFB');
    assert.equal(app.theme.colors.background, '#0B0F17');
    assert.equal(app.theme.colors.telemetry, '#06B6D4');
    assert.equal(Object.keys(app.theme.colors).length, 9);
});

test('reset restores and saves all defaults after switching to a light theme', () => {
    const app = loadTheme();
    app.theme.apply(app.theme.presets.light.colors);
    assert.equal(app.root.dataset.bsTheme, 'light');
    assert.equal(app.root.style.colorScheme, 'light');
    app.theme.reset();
    assert.equal(app.root.dataset.bsTheme, 'dark');
    assert.deepEqual({...app.theme.colors}, {...app.theme.defaults});
    assert.deepEqual(JSON.parse(app.storage.get(storageKey)), {...app.theme.defaults});
});

test('a different tab updates current preferences without writing them back', () => {
    const first = loadTheme();
    const second = loadTheme({storage: first.storage});
    first.theme.apply(first.theme.presets.graphite.colors);
    second.window.dispatchEvent({type: 'storage', key: storageKey, storageArea: second.window.localStorage, newValue: first.storage.get(storageKey)});
    assert.equal(second.theme.colors.energy, '#22C55E');
    assert.equal(second.writes.length, 0);
    second.window.dispatchEvent({type: 'storage', key: null, storageArea: second.window.localStorage, newValue: null});
    assert.deepEqual({...second.theme.colors}, {...second.theme.defaults});
    second.window.dispatchEvent({type: 'storage', key: storageKey, storageArea: {}, newValue: JSON.stringify({energy: '#ABCDEF'})});
    assert.equal(second.theme.colors.energy, '#10B981', 'Session storage and unrelated storage areas are ignored');
});

test('blocked or full storage still allows editing the UI for this page', () => {
    for (const options of [{readBlocked: true, writeBlocked: true}, {writeBlocked: true}]) {
        const app = loadTheme(options);
        assert.equal(app.theme.apply({energy: '#123456'}), false);
        assert.equal(app.properties.get('--app-energy'), '#123456');
        assert.equal(app.theme.three.energy, 0x123456);
        assert.equal(app.theme.storageAvailable, false);
        assert.equal(app.events.at(-1).detail.energy, '#123456');
    }
});

test('changing a theme recolors existing chart lines, bars and doughnuts without replacing data or callbacks', () => {
    const app = loadTheme();
    const samples = [1, 2, 3];
    const customCallback = () => 'Custom label';
    const makeChart = (datasets, tooltip = {callbacks: {label: customCallback}}) => ({
        data: {labels: ['A', 'B', 'C'], datasets},
        options: {plugins: {legend: {labels: {boxWidth: 12}}, tooltip}, scales: {
            x: {ticks: {maxTicksLimit: 8}, grid: {display: false}},
            energy: {ticks: {}, grid: {display: false}}
        }},
        updates: [], update(mode) { this.updates.push(mode); }
    });
    const line = makeChart([
        {themeRole: 'energy', data: samples, tension: .32},
        {themeRole: 'telemetry', data: samples},
        {themeRole: 'energy', themeFillOpacity: .18, data: samples, type: 'bar'},
        {data: samples, borderColor: '#AABBCC'}
    ]);
    const doughnut = makeChart([{themeRole: 'distribution', data: samples}], false);
    app.window.Chart = {defaults: {plugins: {tooltip: {}}}, instances: {line, doughnut}};
    app.theme.apply({energy: '#123456', telemetry: '#ABCDEF', muted: '#789ABC', panel: '#111111', border: '#222222'});
    assert.equal(line.data.datasets[0].borderColor, '#123456');
    assert.equal(line.data.datasets[1].borderColor, '#ABCDEF');
    assert.equal(line.data.datasets[2].backgroundColor, 'rgba(18, 52, 86, 0.18)');
    assert.equal(line.data.datasets[3].borderColor, '#AABBCC');
    assert.equal(line.data.datasets[0].data, samples);
    assert.equal(line.data.datasets[0].tension, .32);
    assert.equal(line.options.plugins.tooltip.callbacks.label, customCallback);
    assert.equal(line.options.plugins.tooltip.backgroundColor, '#111111');
    assert.equal(line.options.scales.x.ticks.maxTicksLimit, 8);
    assert.equal(line.options.scales.x.ticks.color, '#789ABC');
    assert.equal(line.options.scales.x.grid.display, false);
    assert.equal(line.options.scales.energy.ticks.color, '#123456');
    assert.equal(doughnut.data.datasets[0].backgroundColor[0], '#123456');
    assert.equal(doughnut.data.datasets[0].backgroundColor[1], '#ABCDEF');
    assert.equal(doughnut.data.datasets[0].borderColor, '#111111');
    assert.equal(doughnut.options.plugins.tooltip, false);
    assert.deepEqual(line.updates, ['none']);
});

test('preferences can load before Chart.js and configure it once it is available', () => {
    const app = loadTheme({storage: new Map([[storageKey, JSON.stringify({muted: '#123456'})]])});
    app.window.Chart = {defaults: {plugins: {tooltip: {}}}, instances: {}};
    app.documentListeners.get('DOMContentLoaded')();
    assert.equal(app.window.Chart.defaults.color, '#123456');
    assert.equal(app.window.Chart.defaults.plugins.tooltip.titleColor, '#F9FAFB');
});

test('light and dark backgrounds choose readable button foregrounds and native control modes', () => {
    const app = loadTheme();
    app.theme.apply({background: '#FFFFFF', energy: '#000000', muted: '#ABCDEF'});
    assert.equal(app.root.dataset.bsTheme, 'light');
    assert.equal(app.properties.get('--app-on-energy'), '#F9FAFB');
    assert.ok(app.properties.get('--app-select-arrow').includes('%23ABCDEF'));
    app.theme.apply({background: '#000000', energy: '#FFFFFF'});
    assert.equal(app.root.dataset.bsTheme, 'dark');
    assert.equal(app.properties.get('--app-on-energy'), '#0B0F17');
    assert.equal(app.theme.contrast('#000000', '#FFFFFF'), 21);
    assert.equal(app.theme.contrast('#FFFFFF', '#FFFFFF'), 1);
    for (const preset of Object.values(app.theme.presets)) {
        assert.ok(app.theme.contrast(preset.colors.text, preset.colors.panel) >= 4.5);
        assert.ok(app.theme.contrast(preset.colors.text, preset.colors.background) >= 4.5);
    }
});
