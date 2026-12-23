// A small Chrome driver over the DevTools protocol, so the SDK tests need no extra package.
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BINARY = process.env.CHROME_BIN ?? 'google-chrome';
export const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

export async function launch() {
    const profile = mkdtempSync(join(tmpdir(), 'tf-chrome-'));
    const chrome = spawn(BINARY, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--no-sandbox', '--disable-gpu', '--host-resolver-rules=MAP *.test 127.0.0.1', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
    const endpoint = await new Promise((resolve, reject) => {
        let text = '';
        chrome.stderr.on('data', (chunk) => {
            text += chunk;
            const match = text.match(/DevTools listening on (ws:\S+)/);
            if (match) resolve(match[1]);
        });
        chrome.on('error', reject);
        chrome.on('exit', () => reject(new Error(`Chrome stopped: ${text}`)));
    });
    const socket = new WebSocket(endpoint);
    await new Promise((resolve) => socket.addEventListener('open', resolve));
    let id = 0;
    const waiting = new Map();
    const listeners = new Map();
    socket.addEventListener('message', ({ data }) => {
        const message = JSON.parse(data);
        if (message.id) {
            const { resolve, reject } = waiting.get(message.id);
            waiting.delete(message.id);
            return message.error ? reject(new Error(message.error.message)) : resolve(message.result);
        }
        listeners.get(message.sessionId)?.(message);
    });
    const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
        waiting.set(++id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params, sessionId }));
    });

    return {
        /** A tab with its own cookies and storage. */
        async page() {
            const { browserContextId } = await send('Target.createBrowserContext');
            const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
            const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
            const call = (method, params) => send(method, params, sessionId);
            const errors = [];
            let loaded = () => {};
            listeners.set(sessionId, ({ method, params }) => {
                if (method === 'Page.loadEventFired') loaded();
                if (method === 'Runtime.exceptionThrown') errors.push(params.exceptionDetails.exception?.description ?? params.exceptionDetails.text);
                if (method === 'Runtime.consoleAPICalled' && params.type === 'error') errors.push(params.args.map((a) => a.value ?? a.description).join(' '));
                if (method === 'Log.entryAdded' && params.entry.level === 'error') errors.push(`${params.entry.text} ${params.entry.url ?? ''}`);
            });
            await Promise.all(['Page.enable', 'Runtime.enable', 'Log.enable'].map((m) => call(m)));

            return {
                errors,
                call,
                async goto(url, settle = 300) {
                    const done = new Promise((resolve) => { loaded = resolve; });
                    await call('Page.navigate', { url });
                    await done;
                    await sleep(settle);
                },
                async eval(expression) {
                    const { result, exceptionDetails } = await call('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true });
                    if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text);
                    return result.value;
                },
                async screenshot() {
                    return Buffer.from((await call('Page.captureScreenshot', { format: 'png' })).data, 'base64');
                },
                close: () => send('Target.disposeBrowserContext', { browserContextId }),
            };
        },
        async close() {
            const stopped = new Promise((resolve) => chrome.on('exit', resolve));
            await send('Browser.close').catch(() => {});
            await stopped;
            rmSync(profile, { recursive: true, force: true, maxRetries: 5 });
        },
    };
}
