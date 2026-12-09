const assert = require('node:assert/strict');
const { test } = require('node:test');

globalThis.window = {
    docspressManager: {
        screens: [
            { slug: 'docs', view: null, allowed: true },
            ...['shared', 'feedback', 'categories', 'settings', 'example-requests'].map((slug) => ({
                slug, view: slug, allowed: true,
            })),
            { slug: 'templates', view: null, allowed: true, href: 'site-editor.php' },
        ],
    },
};

const source = import('../../src/manager/location.js');
const manager = 'https://example.test/wp-admin/admin.php?page=docspress';

test('utility routes restore the canvas on reload and keep the relevant query values', async () => {
    const { readLocation, locationFor } = await source;
    for (const [view, query] of [['feedback', '&id=19&status=resolved'], ['categories', '&term=4&s=help'], ['settings', '']]) {
        const input = `${manager}&view=${view}${query}`;
        const url = new URL(input);
        const place = readLocation(url.search);
        assert.deepEqual(place, { view, canvas: true, collection: null, focus: null });
        const serialized = new URL(locationFor(input, place));
        assert.deepEqual(Object.fromEntries(serialized.searchParams), Object.fromEntries(url.searchParams));
        assert.equal(locationFor(input, { view: null, canvas: false }), manager);
    }
});

test('docs links to a collection or article still open the existing canvas', async () => {
    const { readLocation, locationFor } = await source;
    const input = `${manager}&view=7&collection=2&focus=8`;
    const place = readLocation(new URL(input).search);
    assert.deepEqual(place, { view: 7, collection: 2, canvas: true, focus: 8 });
    assert.equal(locationFor(input, place), `${manager}&view=7&collection=2`);
});

test('repeated navigation, reloading and browser history keep the canvas and screen parameters together', async (t) => {
    const { readLocation, locationFor } = await source;
    const screens = ['feedback', 'categories', 'settings', 'example-requests'];
    const events = [...screens, 'close', 'back', 'forward', 'reload'];
    const initial = manager + '&view=feedback&id=19&status=resolved';
    let visited = 0;

    function explore(history, cursor, screen, sequence) {
        const url = new URL(history[cursor]);
        const actual = readLocation(url.search);
        assert.equal(actual.view, screen, sequence.join(' → '));
        assert.equal(actual.canvas, screen !== null, sequence.join(' → '));
        assert.equal(url.searchParams.has('id'), history[cursor] === initial, sequence.join(' → '));
        visited += 1;

        if (sequence.length === 4) {
            return;
        }

        for (const event of events) {
            const next = [...sequence, event];
            if (event === 'back' || event === 'forward') {
                const index = Math.min(history.length - 1, Math.max(0, cursor + (event === 'back' ? -1 : 1)));
                explore(history, index, new URL(history[index]).searchParams.get('view'), next);
            } else if (event === 'reload' || event === screen || (event === 'close' && screen === null)) {
                explore(history, cursor, screen, next);
            } else {
                const view = event === 'close' ? null : event;
                const href = locationFor(history[cursor], { view, canvas: view !== null });
                explore([...history.slice(0, cursor + 1), href], cursor + 1, view, next);
            }
        }
    }

    explore([initial], 0, 'feedback', []);
    t.diagnostic(`${visited} state visits to depth 4`);
});

test('a utility-only landing opens its permitted screen and preserves explicit routes', async () => {
    const { readLocation, locationFor } = await source;
    for (const screen of ['feedback', 'categories', 'settings']) {
        const place = readLocation('?page=docspress', screen);
        assert.equal(place.view, screen);
        assert.equal(place.canvas, true);
        assert.equal(locationFor(manager, place), `${manager}&view=${screen}`);
        assert.equal(readLocation('?page=docspress&view=shared', screen).view, 'shared');
        assert.equal(readLocation('?page=docspress&view=7', screen).view, 7);
        assert.equal(readLocation('?page=docspress').canvas, false);
    }
});

test('a registered extension screen round-trips through the manager URL', async () => {
    const { readLocation, locationFor } = await source;
    const url = manager + '&view=example-requests';
    const place = readLocation(new URL(url).search);
    assert.deepEqual(place, { view: 'example-requests', canvas: true, collection: null, focus: null });
    assert.equal(locationFor(url, place), url);
    assert.equal(readLocation('?view=unregistered-screen').view, null);
});

test('a settings section address survives reload and is cleared when leaving Settings', async () => {
    const { readLocation, locationFor } = await source;
    const url = manager + '&view=settings&setting=example-preferences';
    const place = readLocation(new URL(url).search);
    assert.equal(place.setting, 'example-preferences');
    assert.equal(locationFor(url, place), url);
    assert.equal(locationFor(url, { view: 'shared', canvas: true }), manager + '&view=shared');
});

test('a legacy settings fragment opens its tab and becomes a settings URL', async () => {
    const { readLocation, locationFor } = await source;
    const url = new URL(manager + '&view=settings&setting=help-widget#docspress-settings-license');
    const place = readLocation(url.search, null, url.hash);
    assert.equal(place.setting, 'license');
    assert.equal(locationFor(url, place), manager + '&view=settings&setting=license');
});

test('the feedback email shortcut has its own address outside the extension slug namespace', async () => {
    const { readLocation, locationFor, feedbackEmailSetting } = await source;
    const url = manager + '&view=settings&setting=articles%3Afeedback-email';
    const place = readLocation(new URL(url).search);
    assert.equal(place.setting, feedbackEmailSetting);
    assert.equal(locationFor(url, place), url);
    assert.equal(readLocation('?view=settings&setting=feedback').setting, 'feedback');
});
