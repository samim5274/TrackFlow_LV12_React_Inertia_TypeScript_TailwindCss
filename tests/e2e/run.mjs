// The whole system on this computer: real web server, queue worker, scheduler and Chrome, with mock ad platforms.
// `npm run test:e2e`. Nothing leaves the computer. Screenshots go to E2E_SHOTS when it is set.
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { launch, sleep } from '../sdk/browser.mjs';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const APP = `http://127.0.0.1:${process.env.E2E_PORT ?? 8123}`;
const DIR = mkdtempSync(join(tmpdir(), 'trackflow-e2e-'));
const SHOTS = process.env.E2E_SHOTS;
const password = randomBytes(12).toString('hex');
const children = [];
const calls = [];
let sites;
let browser;
let output = '';

// ---- Mock ad platforms and the visitor's websites
let port;
const failOnce = new Set(['retry-1']);
const mock = createServer((request, response) => {
    let body = '';
    request.on('data', (chunk) => { body += chunk; });
    request.on('end', () => {
        const { pathname } = new URL(request.url, 'http://x');
        const json = (status, data) => response.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(data));
        const host = request.headers.host ?? '';
        if (host.startsWith('shop.test') || host.startsWith('clinic.test')) {
            const site = host.startsWith('shop') ? sites.shop.site : sites.clinic.site;
            return response.writeHead(200, { 'Content-Type': 'text/html' }).end(`<!doctype html><html lang="en"><title>Dr Karim, heart specialist</title><script src="${APP}/tracker.js" data-site-id="${site}" async></script><body>Page</body></html>`);
        }
        const platform = pathname.includes('/events') && pathname.startsWith('/meta') ? 'meta' : pathname.startsWith('/tiktok') ? 'tiktok' : pathname.startsWith('/snap') ? 'snapchat' : pathname.startsWith('/google') ? 'google_ads' : pathname === '/webhook' ? 'webhook' : pathname === '/token' ? 'token' : 'other';
        const expired = pathname.includes('222222222222222');
        const id = [...failOnce].find((x) => platform === 'meta' && !expired && body.includes(x));
        const status = expired ? 400 : id ? 503 : 200;
        calls.push({ platform, status, body, path: pathname });
        if (expired) return json(400, { error: { message: 'Error validating access token: Session has expired.', code: 190 } });
        if (id) { failOnce.delete(id); return json(503, {}); }
        if (platform === 'token') return json(200, { access_token: 'short-lived', expires_in: 3600 });
        if (platform === 'google_ads') return json(200, { requestId: 'req-1', requestStatusPerDestination: [{ requestStatus: 'SUCCESS' }] });
        return json(200, { events_received: 1, code: 0, status: 'VALID', message: 'OK' });
    });
});

const env = () => ({
    ...process.env,
    APP_ENV: 'local', APP_DEBUG: 'true', APP_KEY: 'base64:' + randomKey, APP_URL: APP, APP_LOCALE: 'en', DB_CONNECTION: 'sqlite', DB_DATABASE: join(DIR, 'db.sqlite'), DB_URL: '',
    QUEUE_CONNECTION: 'database', CACHE_STORE: 'database', SESSION_DRIVER: 'database', MAIL_MAILER: 'log', LOG_CHANNEL: 'stderr', TRACKFLOW_DASHBOARD_MODE: 'lan', TRACKFLOW_PUBLIC_URL: '',
    META_GRAPH_URL: `${origin}/meta`, TIKTOK_API_URL: `${origin}/tiktok`, SNAPCHAT_API_URL: `${origin}/snap`, GOOGLE_DATA_MANAGER_URL: `${origin}/google`, GOOGLE_OAUTH_TOKEN_URL: `${origin}/token`,
    TRACKFLOW_WEBHOOK_ALLOW_HTTP: 'true', TRACKFLOW_WEBHOOK_UNSAFE_HOSTS: '127.0.0.1', E2E_MOCK: origin, E2E_PASSWORD: password, PHP_CLI_SERVER_WORKERS: '4',
    TRACKFLOW_BACKUP_KEY: '', TRACKFLOW_INDEX_KEY: '', TRACKING_RATE_BROWSER_PER_IP: '1000',
});
const randomKey = randomBytes(32).toString('base64');
let origin;

const php = (...args) => execFileSync('php', args, { cwd: ROOT, env: env(), encoding: 'utf8' });
function background(...args) {
    const child = spawn('php', args, { cwd: ROOT, env: env(), detached: true });
    child.stdout.on('data', (d) => { output += d; });
    child.stderr.on('data', (d) => { output += d; });
    children.push(child);
}
const query = (sql) => JSON.parse(php('-r', `$d = new PDO('sqlite:'.$argv[1]); $d->setAttribute(3, 2); echo json_encode($d->query($argv[2])->fetchAll(PDO::FETCH_ASSOC));`, join(DIR, 'db.sqlite'), sql));
async function until(what, check, seconds = 20) {
    for (const end = Date.now() + seconds * 1000; Date.now() < end; await sleep(300)) {
        const value = check();
        if (value) return value;
    }
    throw new Error(`Timed out: ${what}`);
}
const deliveries = (eventId) => query(`select p.name, d.status, d.attempts, d.error_code from event_deliveries d join tracking_events e on e.id = d.tracking_event_id left join tracking_pixels p on p.id = d.tracking_pixel_id where e.event_id = '${eventId}' order by p.name`);
const settled = (eventId) => () => { const rows = deliveries(eventId); return rows.length && rows.every((r) => ['delivered', 'failed', 'skipped'].includes(r.status)) ? rows : null; };
const api = (secret, body) => fetch(`${APP}/api/v1/events`, { method: 'POST', headers: { Authorization: `Bearer ${secret}`, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) }).then(async (r) => ({ ...(await r.json()), status: r.status }));
const step = async (name, run) => { const start = Date.now(); await run(); console.log(`ok   ${name} (${((Date.now() - start) / 1000).toFixed(1)} s)`); };

const PERSON = { email: 'Rahima.Khatun@example.com', phone: '01712345678', first_name: 'Rahima', client_ip_address: '203.0.113.7', client_user_agent: 'Mozilla/5.0 E2E' };

try {
    await new Promise((resolve) => mock.listen(0, '127.0.0.1', resolve));
    port = mock.address().port;
    origin = `http://127.0.0.1:${port}`;
    writeFileSync(join(DIR, 'db.sqlite'), '');
    php('-r', `(new PDO('sqlite:'.$argv[1]))->exec('pragma journal_mode=wal');`, join(DIR, 'db.sqlite'));
    php('artisan', 'migrate', '--force', '-q');
    sites = JSON.parse(php('tests/e2e/seed.php'));
    background('artisan', 'serve', '--host=127.0.0.1', `--port=${new URL(APP).port}`, '--no-reload');
    background('artisan', 'queue:work', '--sleep=1');
    background('artisan', 'schedule:work');
    for (let i = 0; ; i++) {
        if (await fetch(`${APP}/up`).then((r) => r.ok, () => false)) break;
        if (i > 50) throw new Error('The web server did not start.');
        await sleep(200);
    }
    browser = await launch();
    const shop = (path) => `http://shop.test:${port}${path}`;
    // Headless Chrome names itself, and the bot filter would rightly drop it.
    const visit = async () => {
        const page = await browser.page();
        await page.call('Network.setUserAgentOverride', { userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36' });
        return page;
    };
    const visitor = await visit();
    const uuid = (event) => query(`select event_id from tracking_events where event_name = '${event}' order by id desc limit 1`)[0]?.event_id;

    await step('A browser page view reaches every platform', async () => {
        await visitor.goto(shop('/product?fbclid=abc123'), 800);
        const id = await until('the page view', () => uuid('PageView'));
        const rows = await until('its deliveries', settled(id));
        assert.deepEqual(rows.filter((r) => ['Meta main', 'TikTok', 'Own endpoint'].includes(r.name)).map((r) => r.status), ['delivered', 'delivered', 'delivered']);
    });
    await step('A server event, and its browser copy is a duplicate', async () => {
        const event = { event_name: 'Purchase', event_id: 'order-1001', event_source_url: shop('/thanks'), user_data: { ...PERSON, gclid: 'gclid-1' }, custom_data: { value: 1499, currency: 'BDT', order_id: 'order-1001' }, consent: { marketing: true } };
        assert.equal((await api('shop-secret', event)).status, 202);
        assert.equal((await api('shop-secret', event)).duplicate, true);
        await visitor.eval(`TrackFlow.track('Purchase', { value: 1499, currency: 'BDT' }, { event_id: 'order-1001' })`);
        await until('the browser copy', () => query(`select duplicate_count n from tracking_events where event_id = 'order-1001'`)[0].n === 2);
        const rows = await until('its deliveries', settled('order-1001'));
        assert.deepEqual(Object.fromEntries(rows.map((r) => [r.name, r.status])), { 'Google Ads': 'delivered', 'Meta expired': 'failed', 'Meta main': 'delivered', 'Own endpoint': 'delivered', Snapchat: 'delivered', TikTok: 'delivered' });
        assert.equal(calls.filter((c) => c.platform === 'meta' && c.status === 200 && c.body.includes('order-1001')).length, 1);
        assert.ok(!calls.some((c) => c.platform === 'meta' && c.body.toLowerCase().includes('rahima')), 'identities are hashed');
    });
    await step('An expired token fails once, without retries', async () => {
        const bad = deliveries('order-1001').find((r) => r.name === 'Meta expired');
        assert.equal(bad.attempts, 1);
        assert.equal(query(`select count(*) n from failed_event_records where resolved_at is null`)[0].n > 0, true);
    });
    await step('Consent denied: nothing is sent', async () => {
        await visitor.eval(`TrackFlow.consent('denied')`);
        const before = query('select count(*) n from tracking_events')[0].n;
        await visitor.eval(`TrackFlow.track('Lead', {})`);
        await sleep(800);
        assert.equal(query('select count(*) n from tracking_events')[0].n, before);
        assert.equal((await api('shop-secret', { event_name: 'Lead', event_id: 'denied-1', user_data: PERSON, consent: { marketing: false } })).status, 202);
        await sleep(1500);
        assert.ok(!calls.some((c) => c.body.includes('denied-1')));
        assert.equal(query(`select count(*) n from tracking_events where event_id = 'denied-1'`)[0].n, 0);
        await visitor.eval(`TrackFlow.consent('granted')`);
    });
    await step('An excluded page: refused by the browser and the server', async () => {
        const before = query('select count(*) n from tracking_events')[0].n;
        await visitor.goto(shop('/private/report'), 800);
        await api('shop-secret', { event_name: 'Lead', event_id: 'private-1', event_source_url: shop('/private/report'), user_data: PERSON });
        await sleep(800);
        assert.equal(query('select count(*) n from tracking_events')[0].n, before);
    });
    await step('Healthcare mode: no identity or health data anywhere', async () => {
        const page = await visit();
        const from = calls.length;
        await page.goto(`http://clinic.test:${port}/doctors/heart-specialist?patient=Rahima`, 500);
        await page.eval(`TrackFlow.consent('granted'); TrackFlow.identify({ email: 'Rahima.Khatun@example.com' }); TrackFlow.track('Lead', { value: 500, diagnosis: 'angina', doctor: 'Dr Karim' }, { event_id: 'clinic-b' })`);
        await api('clinic-secret', { event_name: 'Lead', event_id: 'clinic-s', event_source_url: `http://clinic.test:${port}/doctors/heart-specialist?patient=Rahima`, user_data: PERSON, custom_data: { value: 500, diagnosis: 'angina', department: 'Cardiology' }, consent: { marketing: true } });
        await api('clinic-secret', { event_name: 'BookedHeartSurgery', event_id: 'clinic-x', user_data: PERSON, consent: { marketing: true } });
        await until('the clinic events', () => settled('clinic-s')() && settled('clinic-b')(), 25);
        const sent = calls.slice(from).filter((c) => c.path !== '/token').map((c) => c.body).join('\n');
        const stored = JSON.stringify([query(`select * from tracking_events where website_id = ${sites.clinic.id}`), query(`select * from tracking_logs where website_id = ${sites.clinic.id}`), query(`select * from event_deliveries where tracking_event_id in (select id from tracking_events where website_id = ${sites.clinic.id})`)]);
        assert.ok(sent.includes('clinic-s'));
        const hash = (text) => execFileSync('php', ['-r', `echo hash('sha256', $argv[1]);`, text], { encoding: 'utf8' });
        for (const secret of ['rahima', 'heart', 'doctors', 'angina', 'cardiology', 'karim', '1712345678', 'patient', hash('rahima.khatun@example.com'), hash('8801712345678'), hash('rahima')]) {
            assert.ok(!sent.toLowerCase().includes(secret), `sent: ${secret}`);
            assert.ok(!stored.toLowerCase().includes(secret), `stored: ${secret}`);
        }
        // The IP address stays, as the settings page says, except for the pixel that has it switched off.
        assert.ok(!calls.slice(from).some((c) => c.platform === 'webhook' && c.body.includes('203.0.113.7')), 'the IP switch');
        assert.ok(calls.slice(from).some((c) => c.platform === 'meta' && c.body.includes('203.0.113.7')));
        assert.equal(query(`select count(*) n from tracking_events where event_id = 'clinic-x'`)[0].n, 0);
        await page.close();
    });
    const retry = api('shop-secret', { event_name: 'Purchase', event_id: 'retry-1', event_source_url: shop('/thanks'), user_data: PERSON, custom_data: { value: 10, currency: 'BDT' }, consent: { marketing: true } });

    // ---- Every dashboard page, in both languages and themes, on a computer and a phone
    const signIn = async (language) => {
        const page = await browser.page();
        await page.goto(`${APP}/`);
        assert.equal(await page.eval('location.pathname'), '/login');
        await page.eval(`document.querySelector('#email').value = 'owner-${language}@example.com'; document.querySelector('#password').value = '${password}'; document.querySelector('form').submit()`);
        await sleep(2000);
        assert.equal(await page.eval('location.pathname'), '/');
        assert.equal(await page.eval('document.documentElement.lang'), language);
        return page;
    };
    if (SHOTS) mkdirSync(SHOTS, { recursive: true });
    const PAGES = ['/', '/analytics', '/ad-spend', '/events', '/logs', '/quality', '/failed', '/queue', '/websites', `/websites/${sites.shop.id}`, ...['install', 'domains', 'tracking', 'privacy', 'keys', 'settings'].map((t) => `/websites/${sites.clinic.id}#${t}`), '/integrations', '/pixels', '/mappings', '/rules', '/test-events', '/privacy', '/docs', '/settings', '/users', '/account'];
    const problems = [];
    // One tab per language and screen size, side by side.
    await step(`${PAGES.length} dashboard pages in 2 languages, 2 themes and 2 screen sizes`, () => Promise.all(['en', 'bn'].flatMap((language) => [['computer', 1280], ['phone', 390]].map(async ([device, width]) => {
        const page = await signIn(language);
        await page.call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: device === 'phone' });
        for (const theme of ['light', 'dark']) {
            await page.eval(`localStorage.setItem('theme', '${theme}')`);
            for (const path of PAGES) {
                await page.goto('about:blank', 0);
                page.errors.length = 0;
                await page.goto(APP + path, 0);
                // A busy computer may need longer. A page that never appears still fails below.
                for (let i = 0; i < 100 && !(await page.eval(`!!document.querySelector('h1')?.textContent && document.body.innerText.length >= 100`)); i++) await sleep(100);
                await sleep(300);
                const seen = await page.eval(`({ lang: document.documentElement.lang, theme: document.documentElement.dataset.theme, title: document.querySelector('h1')?.textContent, wide: document.documentElement.scrollWidth - innerWidth, text: document.body.innerText.length })`);
                const where = `${language} ${theme} ${device} ${path}`;
                if (seen.lang !== language || seen.theme !== theme || !seen.title || seen.text < 100) problems.push(`${where}: not shown properly ${JSON.stringify(seen)}`);
                if (seen.wide > 0) problems.push(`${where}: ${seen.wide}px too wide`);
                if (page.errors.length) problems.push(`${where}: ${page.errors.join(' | ')}`);
                if (SHOTS && (device === 'computer') === (theme === 'light')) {
                    const height = Math.min(2400, await page.eval('document.documentElement.scrollHeight'));
                    const { data } = await page.call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width, height, scale: 1 } });
                    writeFileSync(join(SHOTS, `${language}-${device}-${path.replace(/[^a-z0-9]+/g, '_') || 'home'}.png`), Buffer.from(data, 'base64'));
                }
            }
        }
        await page.close();
    }))));
    if (problems.length) throw new Error(`Page problems:\n${problems.join('\n')}`);

    await step('A platform outage is retried and then delivered', async () => {
        assert.equal((await retry).status, 202);
        const rows = await until('the retry', settled('retry-1'), 60);
        assert.deepEqual(rows.find((r) => r.name === 'Meta main'), { name: 'Meta main', status: 'delivered', attempts: 2, error_code: null });
    });
    await step('The scheduler ran and no job crashed', async () => {
        assert.equal(query('select count(*) n from failed_jobs')[0].n, 0);
        await until('the scheduler', () => /trackflow:sweep/.test(output), 65);
        assert.ok(!/rahima/i.test(output), 'logs hold no personal data');
    });
    assert.deepEqual(calls.filter((c) => c.platform === 'other'), []);
    console.log('All end-to-end checks passed.');
} catch (error) {
    // Request lines would push the errors out of view.
    const log = output.split('\n').filter((line) => !/ ~ [\d.]+m?s$/.test(line)).join('\n');
    let crashed;
    try { crashed = query('select failed_at, payload, exception from failed_jobs').map((j) => `${j.failed_at} ${JSON.parse(j.payload).displayName}\n${j.exception}`).join('\n\n'); } catch (e) { crashed = `not readable: ${e.message}`; }
    console.error(`FAILED: ${error.stack}\n--- failed jobs ---\n${crashed || 'none'}\n--- application output ---\n${log.slice(-20000)}`);
    process.exitCode = 1;
} finally {
    await browser?.close();
    for (const child of children) try { process.kill(-child.pid); } catch { /* already stopped */ }
    mock.close();
    mock.closeAllConnections();
    rmSync(DIR, { recursive: true, force: true, maxRetries: 5 });
}
