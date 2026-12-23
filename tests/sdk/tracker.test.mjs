// Runs the built public/tracker.js in Chrome against a local mock of the API: `npm run test:sdk`.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { launch, sleep } from './browser.mjs';

const SDK = readFileSync(new URL('../../public/tracker.js', import.meta.url));
const BASE = {
    auto: { page_view: true, spa: true, forms: false, clicks: false, product_view: false },
    cookies: true, consent_mode: 'none', meta_pixel_bridge: false, disabled_events: [], currency: 'BDT', rules: [],
    attribution: { model: 'last_touch', window_days: 90, capture_utm: true, capture_click_ids: true },
};
const rule = (extra) => ({ id: 1, trigger_type: 'click', selector: '#buy', url_operator: 'any', url_value: null, url_conditions: null, event_name: 'Contact', parameters: [], value: null, currency: null, once_per_page: false, stop_others: false, ...extra });

let browser, server, origin;
let config = BASE;
let events = [];
let respond = () => 202;
let configQuery = '';

before(async () => {
    server = createServer((request, response) => {
        const url = new URL(request.url, 'http://x');
        const cors = { 'Access-Control-Allow-Origin': '*' };
        if (url.pathname === '/tracker.js') return response.writeHead(200, { 'Content-Type': 'text/javascript' }).end(SDK);
        if (url.pathname.endsWith('/config')) {
            configQuery = url.search;
            return response.writeHead(200, { ...cors, 'Content-Type': 'application/json' }).end(JSON.stringify({ ...config, ...(url.searchParams.get('preview') === 'good' ? { preview: true } : {}) }));
        }
        if (url.pathname.endsWith('/collect')) {
            let body = '';
            request.on('data', (chunk) => { body += chunk; });
            return request.on('end', async () => {
                const status = await respond();
                if (status === 202) events.push(...JSON.parse(body).events);
                response.writeHead(status, cors).end('{}');
            });
        }
        if (url.pathname === '/favicon.ico') return response.writeHead(204).end();
        response.writeHead(200, { 'Content-Type': 'text/html', 'Content-Security-Policy': "style-src 'none'" })
            .end(`<!doctype html><html lang="${url.searchParams.get('lang') ?? 'en'}"><title>Dr Karim</title><body><button id="buy">Buy</button><form id="f"><button id="go">Go</button></form>
                <script>document.getElementById('f').addEventListener('submit', (e) => e.preventDefault())</script><script src="/tracker.js" data-site-id="TF-1"></script></body></html>`);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://shop.test:${server.address().port}`;
    browser = await launch();
});
after(async () => { await browser?.close(); server?.close(); });

async function open(path, settings = {}) {
    config = { ...BASE, ...settings };
    events = [];
    respond = () => 202;
    const page = await browser.page();
    await page.goto(origin + path);
    return page;
}
const names = () => events.map((e) => e.event_name);
const banner = (selector) => `[...document.querySelectorAll('div[data-tf-ignore]')].map((h) => h.shadowRoot.querySelector('${selector}')).find(Boolean)`;

test('a normal page sends a page view with campaign and identity', async () => {
    const page = await open('/a?utm_source=fb&fbclid=C1');
    await page.eval(`TrackFlow.identify({ email: 'a@example.com' }); TrackFlow.track('Lead')`);
    await sleep(250);
    assert.deepEqual(names(), ['PageView', 'Lead']);
    assert.equal(events[0].context.utm.source, 'fb');
    assert.match(events[0].user_data.fbc, /^fb\.1\.\d+\.C1$/);
    assert.equal(events[1].user_data.email, 'a@example.com');
    assert.deepEqual(page.errors, []);
    await page.close();
});

test('excluded pages send nothing, also after in-page navigation', async () => {
    const exclude = [['prefix', '/patient'], ['wildcard', '/reports/*/x'], ['contains', 'tab=lab'], ['exact', '/রোগী']];
    const page = await open('/patient/7?x=1', { privacy: { exclude } });
    await page.eval(`TrackFlow.track('Lead')`);
    for (const path of ['/reports/9/x', '/a?tab=lab', '/%E0%A6%B0%E0%A7%8B%E0%A6%97%E0%A7%80/']) await page.eval(`history.pushState({}, '', '${path}')`);
    await sleep(300);
    assert.deepEqual(events, []);
    assert.doesNotMatch(await page.eval('document.cookie'), /_tf_/);
    await page.eval(`history.pushState({}, '', '/open')`);
    await sleep(300);
    assert.deepEqual(names(), ['PageView']);
    await page.close();
});

test('healthcare mode keeps identity and health data in the browser', async () => {
    const page = await open('/doctors/cardiology?patient_id=9&utm_source=fb&fbclid=C1', {
        consent_mode: 'opt_in', cookies: false, attribution: { ...BASE.attribution, capture_utm: false, capture_click_ids: false },
        privacy: { strict: { events: ['PageView', 'Contact'], paths: ['/about', '/branches/*'], keys: ['department'], click_ids: false } },
    });
    await page.eval(`document.cookie = '_fbp=fb.1.1.VISITOR'; TrackFlow.setConfig({ clicks: true, forms: true }); TrackFlow.identify({ email: 'a@example.com', phone: '01712345678' })`);
    assert.deepEqual(events, [], 'waits for consent');
    await page.eval(`TrackFlow.consent('granted'); TrackFlow.track('Purchase', { value: 5 }); TrackFlow.track('Contact', { department: 'opd', doctor: 'Karim' }); document.getElementById('go').click(); history.pushState({}, '', '/branches/dhaka?p=1')`);
    await sleep(300);
    assert.deepEqual(names(), ['PageView', 'Contact', 'PageView']);
    for (const event of events) {
        assert.deepEqual(event.user_data, {});
        assert.deepEqual(Object.keys(event.context), ['sdk_version']);
    }
    assert.equal(events[0].event_source_url, `${origin}/`);
    assert.equal(events[2].event_source_url, `${origin}/branches/dhaka`);
    assert.deepEqual(events[1].custom_data, { department: 'opd' });
    assert.doesNotMatch(JSON.stringify(events), /Karim|C1|VISITOR|example|1712345678|cardiology|patient/);
    await page.close();
});

test('a batch that fails while consent is withdrawn is not sent again', async () => {
    const page = await open('/a');
    events = [];
    let release;
    respond = () => new Promise((resolve) => { release = () => resolve(503); });
    await page.eval(`TrackFlow.track('Lead')`);
    await sleep(250);
    await page.eval(`TrackFlow.consent('denied')`);
    release();
    respond = () => 202;
    await sleep(1800);
    assert.deepEqual(events, []);
    await page.close();
});

test('a failed batch is retried with the same event ID', async () => {
    const page = await open('/a');
    events = [];
    let calls = 0;
    respond = () => (++calls === 1 ? 503 : 202);
    const id = await page.eval(`TrackFlow.track('Lead')`);
    await sleep(1900);
    assert.equal(calls, 2);
    assert.deepEqual(events.map((e) => e.event_id), [id]);
    await page.close();
});

test('the consent banner works in both languages and can be reopened', async () => {
    const page = await open('/a?lang=bn', { consent_mode: 'opt_in', banner: { language: 'auto', privacy_url: 'https://shop.test/privacy' } });
    const [reject, accept] = await page.eval(`['denied','granted'].map((c) => { const b = ${banner('[data-choice="X"]').replace("'[data-choice=\"X\"]'", "'[data-choice=\"' + c + '\"]'")}; const s = getComputedStyle(b), r = b.getBoundingClientRect(); return { text: b.textContent, look: [s.backgroundColor, s.color, s.fontWeight, s.fontSize, Math.round(r.width), Math.round(r.height)] }; })`);
    assert.equal(accept.text, 'সম্মতি দিন');
    assert.deepEqual(reject.look, accept.look);
    assert.ok(accept.look[5] >= 44);
    assert.deepEqual(events, []);
    assert.equal(await page.eval(`${banner('[role=dialog]')}.getAttribute('aria-label')`), 'গোপনীয়তার পছন্দ');

    await page.eval(`${banner('[data-choice=denied]')}.click()`);
    await sleep(250);
    assert.deepEqual(events, []);
    assert.equal(await page.eval(`!!(${banner('[role=dialog]')})`), false);
    await page.eval(`${banner('button')}.click()`);
    assert.equal(await page.eval(`document.activeElement.shadowRoot.activeElement.getAttribute('role')`), 'dialog');
    await page.eval(`${banner('[data-choice=granted]')}.click(); TrackFlow.track('Lead')`);
    await sleep(250);
    assert.deepEqual(names(), ['Lead']);

    await page.goto(`${origin}/a?lang=en`);
    assert.equal(await page.eval(`!!(${banner('[role=dialog]')})`), false, 'asks once');
    await page.eval('TrackFlow.showConsent()');
    assert.equal(await page.eval(`${banner('[data-choice=granted]')}.textContent`), 'Accept');
    assert.deepEqual(page.errors, []);
    await page.close();
});

test('rules combine conditions and stop later rules', async () => {
    const page = await open('/shop/a', { rules: [
        rule({ id: 1, event_name: 'First', url_operator: 'starts_with', url_value: '/shop', url_conditions: [{ operator: 'not_contains', value: 'admin' }], stop_others: true }),
        rule({ id: 2, event_name: 'Second' }),
    ] });
    await page.eval(`document.getElementById('buy').click(); history.pushState({}, '', '/shop/admin'); document.getElementById('buy').click()`);
    await sleep(300);
    assert.deepEqual(names().filter((n) => n !== 'PageView'), ['First', 'Second']);
    await page.close();
});

test('preview lists events without sending them, and an invalid token changes nothing', async () => {
    const page = await open('/a#tf-preview=good', { consent_mode: 'opt_in', rules: [rule({ name: 'Buy button' })] });
    assert.equal(configQuery, '?preview=good');
    await page.eval(`document.getElementById('buy').click()`);
    await sleep(250);
    assert.deepEqual(events, []);
    const text = await page.eval(`${banner('strong')}.parentNode.textContent`);
    assert.match(text, /Contact \(rule: Buy button\)Would wait for consent/);
    await page.close();

    const normal = await open('/a#tf-preview=expired');
    assert.deepEqual(names(), ['PageView']);
    await normal.close();
});
