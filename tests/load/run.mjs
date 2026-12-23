// How many browser events can this computer accept? `npm run test:load`
// Uses the MySQL settings from .env with DB_DATABASE=trackflow_test (LOAD_DB to change), nginx and PHP-FPM when
// they are installed, otherwise PHP's own server. Everything it creates is removed again. Nothing is sent out.
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { Agent, request } from 'node:http';
import { cpus, tmpdir, totalmem } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const PORT = Number(process.env.LOAD_PORT ?? 8126);
const SECONDS = Number(process.env.LOAD_SECONDS ?? 10);
const LEVELS = (process.env.LOAD_CONNECTIONS ?? '1,10,50').split(',').map(Number);
const DIR = mkdtempSync(join(tmpdir(), 'trackflow-load-'));
const DATABASE = process.env.LOAD_DB ?? 'trackflow_test';
if (!DATABASE.endsWith('_test')) throw new Error('LOAD_DB must end in _test.');
const env = {
    ...process.env, APP_ENV: 'production', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'), DB_CONNECTION: 'mysql', DB_DATABASE: DATABASE, DB_URL: '',
    QUEUE_CONNECTION: 'database', CACHE_STORE: 'file', LOG_CHANNEL: 'stderr', TRACKING_RATE_BROWSER_PER_IP: '100000000', TRACKING_RATE_BROWSER_PER_SITE: '100000000', TRACKFLOW_TRUSTED_PROXIES: '127.0.0.1',
    // Its own caches, so the project's are not touched.
    APP_CONFIG_CACHE: join(DIR, 'config.php'), APP_ROUTES_CACHE: join(DIR, 'routes.php'), APP_EVENTS_CACHE: join(DIR, 'events.php'), VIEW_COMPILED_PATH: join(DIR, 'views'), CACHE_PREFIX: 'load-',
};
const php = (...args) => execFileSync('php', args, { cwd: ROOT, env, encoding: 'utf8' }).trim();
const children = [];
const start = (command, args, extra = {}) => { const child = spawn(command, args, { cwd: ROOT, env: { ...env, ...extra }, stdio: 'ignore', detached: true }); children.push(child); };
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const sleepUntilUp = async () => { for (let i = 0; i < 50; i++) { if (await fetch(`http://127.0.0.1:${PORT}/up`).then((r) => r.ok, () => false)) return; await sleep(200); } throw new Error('The web server did not start.'); };

async function level(connections, site) {
    const agent = new Agent({ keepAlive: true, maxSockets: connections });
    const times = [];
    const statuses = {};
    const end = Date.now() + SECONDS * 1000;
    const one = () => new Promise((resolve) => {
        const body = JSON.stringify({ site_id: site, events: [{ event_name: 'PageView', event_id: randomUUID(), event_source_url: 'https://load.example/product/1?utm_source=test', context: { client_id: randomUUID(), title: 'Product' }, user_data: { fbp: 'fb.1.1.1' } }] });
        const from = performance.now();
        const call = request({ agent, host: '127.0.0.1', port: PORT, path: '/api/v1/collect', method: 'POST', headers: { 'Content-Type': 'text/plain', 'Content-Length': Buffer.byteLength(body), Origin: 'https://load.example', Accept: 'application/json', 'User-Agent': 'Mozilla/5.0 (X11; Linux x86_64) Chrome/143.0.0.0', 'X-Forwarded-For': `198.51.100.${1 + Math.floor(Math.random() * 250)}` } }, (response) => {
            response.resume();
            response.on('end', () => { times.push(performance.now() - from); statuses[response.statusCode] = (statuses[response.statusCode] ?? 0) + 1; resolve(); });
        });
        call.on('error', (error) => { statuses[error.code] = (statuses[error.code] ?? 0) + 1; resolve(); });
        call.end(body);
    });
    await Promise.all(Array.from({ length: connections }, async () => { while (Date.now() < end) await one(); }));
    agent.destroy();
    times.sort((a, b) => a - b);
    const at = (share) => `${times[Math.floor(times.length * share)]?.toFixed(0)} ms`;
    return { connections, 'events/s': Math.round((statuses[202] ?? 0) / SECONDS), median: at(0.5), p95: at(0.95), p99: at(0.99), answers: JSON.stringify(statuses) };
}

let site;
try {
    mkdirSync(join(DIR, 'views'));
    site = php('tests/load/site.php', 'create');
    php('artisan', 'config:cache');
    php('artisan', 'route:cache');
    const fpm = ['/usr/sbin/php-fpm8.4', '/usr/sbin/php-fpm8.3', '/usr/sbin/php-fpm8.5'].find(existsSync);
    const real = fpm && existsSync('/usr/sbin/nginx');
    const workers = cpus().length * 2;
    if (real) {
        writeFileSync(join(DIR, 'fpm.conf'), `[global]\nerror_log=${DIR}/fpm.log\ndaemonize=no\n[www]\nlisten=${DIR}/fpm.sock\npm=static\npm.max_children=${workers}\nclear_env=no\n`);
        writeFileSync(join(DIR, 'nginx.conf'), `daemon off; pid ${DIR}/nginx.pid; error_log ${DIR}/nginx.log; worker_processes 2; events { worker_connections 1024; }
http { access_log off; client_body_temp_path ${DIR}/a; proxy_temp_path ${DIR}/b; fastcgi_temp_path ${DIR}/c; uwsgi_temp_path ${DIR}/d; scgi_temp_path ${DIR}/e;
server { listen 127.0.0.1:${PORT}; root ${ROOT}public; location / { try_files $uri /index.php?$query_string; }
location = /index.php { include /etc/nginx/fastcgi_params; fastcgi_pass unix:${DIR}/fpm.sock; fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name; } } }`);
        start(fpm, ['-y', join(DIR, 'fpm.conf'), '-d', 'opcache.enable=1']);
        start('/usr/sbin/nginx', ['-c', join(DIR, 'nginx.conf')]);
    } else {
        start('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'public', 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { PHP_CLI_SERVER_WORKERS: String(workers) });
    }
    await sleepUntilUp();
    await level(4, site); // Warm up
    console.log(`${cpus()[0].model}, ${cpus().length} threads, ${Math.round(totalmem() / 1024 ** 3)} GB; ${real ? 'nginx + PHP-FPM' : "PHP's own server"}, ${workers} PHP processes, MySQL; ${SECONDS} s each`);
    const results = [];
    for (const connections of LEVELS) results.push(await level(connections, site));
    console.table(results);

    // Two workers empty the queue. The website has no pixels, so this measures TrackFlow and not a platform.
    const before = JSON.parse(php('tests/load/site.php', 'count', site));
    for (let i = 0; i < 2; i++) start('php', ['artisan', 'queue:work', '--sleep=1']);
    await sleep(1000);
    const first = JSON.parse(php('tests/load/site.php', 'count', site)).waiting;
    const from = performance.now();
    await sleep(Math.min(SECONDS, 10) * 1000);
    const left = JSON.parse(php('tests/load/site.php', 'count', site)).waiting;
    console.log(`Stored ${before.events} events. Two queue workers processed about ${Math.round((first - left) / ((performance.now() - from) / 1000))} events/s${left ? '' : ' (queue ran empty)'}.`);
    if (results.some((r) => Object.keys(JSON.parse(r.answers)).some((code) => code !== '202'))) process.exitCode = 1;
} finally {
    for (const child of children) try { process.kill(-child.pid); } catch { /* already stopped */ }
    await sleep(700);
    if (site) php('tests/load/site.php', 'remove', site);
    rmSync(DIR, { recursive: true, force: true });
}
