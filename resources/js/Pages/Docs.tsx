import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { FilterSelect } from '@/components/filters';
import { Card, Code, PageHeader } from '@/components/ui';
import { tr, tx } from '@/i18n';

type Site = { id: number; name: string; public_id: string; url: string | null };
type Props = { baseUrl: string; sites: Site[]; limits: { payload_kb: number; batch: number; browser_per_ip: number; server_per_key: number }; eventNames: string[] };
const SECTIONS = [['sdk', tr('JavaScript SDK')], ['send', tr('Send events')], ['status', tr('Read event status')], ['stats', tr('Read statistics')], ['fields', tr('Event fields')], ['errors', tr('Responses and limits')], ['webhooks', tr('Webhook signatures')]];

const Section = ({ id, title, children }: { id: string; title: string; children: ReactNode }) => <section id={id} className="scroll-mt-20"><Card title={title}><div className="space-y-4 text-sm">{children}</div></Card></section>;
const Endpoint = ({ method, path }: { method: string; path: string }) => <p className="font-mono text-sm break-all"><strong>{method}</strong> {path}</p>;
const Table = ({ head, rows }: { head: string[]; rows: ReactNode[][] }) => <div className="-mx-5 overflow-x-auto"><table className="table"><thead><tr>{head.map((h) => <th key={h}>{h}</th>)}</tr></thead><tbody>{rows.map((r, i) => <tr key={i}>{r.map((c, j) => <td key={j} className={j === 0 ? 'font-mono text-xs leading-5 whitespace-nowrap' : ''}>{c}</td>)}</tr>)}</tbody></table></div>;

export default function Docs({ baseUrl, sites, limits, eventNames }: Props) {
    const [siteId, setSiteId] = useState(sites[0]?.id);
    const site = sites.find((s) => s.id === siteId);
    const publicId = site?.public_id ?? 'PUBLIC_SITE_ID';
    const url = site?.url ?? 'https://shop.example.com';
    return (
        <>
            <Head title={tr('API documentation')} />
            <PageHeader title={tr('API documentation')} description={tr('Examples use the website you choose. Secret keys are never filled in.')} actions={sites.length > 0 && <FilterSelect label={tr('Example website')} value={siteId} onChange={(v) => setSiteId(Number(v))} options={sites.map((s) => ({ value: s.id, label: s.name }))} />} />
            <div className="grid gap-8 lg:grid-cols-[1fr_11rem]">
                <div className="min-w-0 space-y-5">
                    <Section id="sdk" title={tr('JavaScript SDK')}>
                        <p>{tx('Add this inside {0}:', <code>&lt;head&gt;</code>)}</p>
                        <Code>{`<script src="${baseUrl}/tracker.js" data-site-id="${publicId}" async></script>`}</Code>
                        <Table head={[tr('Method'), tr('What it does')]} rows={[
                            ['track(name, data, options)', <>{tx('Sends an event and returns its ID. Pass {0} to set the ID yourself.', <code>options.event_id</code>)}</>],
                            ['pageView(data)', tr('Sends PageView. Only needed when automatic page views are off.')],
                            ['identify(userData)', tr('Adds email, phone, name or your own user ID to later events. null clears it. Kept in memory only.')],
                            ['consent(status)', <>{tx('{0}, {1}, or {2}. Remembered for 180 days. Denied clears tracking cookies.', <code>'granted'</code>, <code>'denied'</code>, <code>{'{ marketing, analytics }'}</code>)}</>],
                            ['setConfig(config)', <>{tx('Overrides for this page: {0}, {1}, {2}, {3}, {4}, {5}, {6}.', <code>page_view</code>, <code>spa</code>, <code>forms</code>, <code>clicks</code>, <code>product_view</code>, <code>currency</code>, <code>debug</code>)}</>],
                        ]} />
                        <p>{tr('The script loads asynchronously. To call it before it is ready, queue the call:')}</p>
                        <Code>{`window.TrackFlow = window.TrackFlow || [];\nTrackFlow.push(['consent', 'granted']);\nTrackFlow.push(['identify', { email: 'buyer@example.com', external_id: 'customer-42' }]);\nTrackFlow.push(['track', 'Lead', { value: 25, currency: 'USD' }]);`}</Code>
                        <p>{tx('Or mark up an element. Every {0} attribute becomes a parameter; {1} excludes an area.', <code>data-tf-*</code>, <code>data-tf-ignore</code>)}</p>
                        <Code>{`<button data-tf-event="AddToCart" data-tf-value="1499" data-tf-currency="BDT">Add to cart</button>`}</Code>
                    </Section>
                    <Section id="send" title={tr('Send events')}>
                        <Endpoint method="POST" path={`${baseUrl}/api/v1/events`} />
                        <p>{tr('Call it from your server with the website’s secret key, or an API key that may send events. The key decides which website the event belongs to.')}</p>
                        <Code>{`curl -X POST ${baseUrl}/api/v1/events \\\n  -H "Authorization: Bearer YOUR_SECRET_KEY" \\\n  -H "Content-Type: application/json" \\\n  -d '{\n    "event_name": "Purchase",\n    "event_id": "ORDER-1001",\n    "event_source_url": "${url}",\n    "user_data": {\n      "email": "buyer@example.com",\n      "phone": "+8801712345678",\n      "client_ip_address": "203.0.113.7",\n      "client_user_agent": "Mozilla/5.0 ..."\n    },\n    "custom_data": { "value": 1499, "currency": "BDT", "order_id": "ORDER-1001" },\n    "consent": { "marketing": true }\n  }'`}</Code>
                        <p>{tr('Response, 202:')}</p><Code copy={false}>{`{ "accepted": true, "duplicate": false, "event_id": "ORDER-1001", "status": "accepted" }`}</Code>
                        <p>{tx('For up to {0} events at once, send {1}. The answer then has one entry per event under {2}.', limits.batch, <code>{'{ "events": [ … ] }'}</code>, <code>results</code>)}</p>
                        <p>{tx('{0} Events are unique by website, event name and event ID. Give the browser and server copies the same ID: the first is processed and the second answers {1}.', <strong>{tr('Deduplication.')}</strong>, <code>duplicate</code>)}</p>
                    </Section>
                    <Section id="status" title={tr('Read event status')}><Endpoint method="GET" path={`${baseUrl}/api/v1/events/{event_id}`} /><Code copy={false}>{`{ "data": [ {\n  "event_id": "ORDER-1001", "event_name": "Purchase", "status": "delivered", "source": "server",\n  "received_at": "2026-12-23T10:00:00+00:00", "completed_at": "2026-12-23T10:00:01+00:00",\n  "deliveries": [ { "platform": "meta", "status": "delivered", "attempts": 1, "delivered_at": "2026-12-23T10:00:01+00:00", "error": null } ]\n} ] }`}</Code></Section>
                    <Section id="stats" title={tr('Read statistics')}><Endpoint method="GET" path={`${baseUrl}/api/v1/stats?from=2026-12-01&to=2026-12-31`} /><p>{tr('Totals, days, platforms and event types for the key’s website, over at most 366 days.')}</p></Section>
                    <Section id="fields" title={tr('Event fields')}>
                        <Table head={[tr('Field'), tr('Rule')]} rows={[
                            ['event_name', tr('Required, up to 50 characters. Standard names: {0}. Any other name is a custom event.', eventNames.join(', '))],
                            ['event_id', tr('Required, up to 128 characters without spaces.')],
                            ['event_time', tr('Unix seconds. Now if omitted; at most 7 days old.')],
                            ['event_source_url', tr('Page URL. Meta, TikTok and Snapchat need it for website events.')],
                            ['action_source', tr('website (default), app, phone_call, physical_store, email, chat, system_generated, business_messaging or other.')],
                            ['user_data', tr('email, phone, first_name, last_name, gender, date_of_birth, city, state, zip, country, external_id, client_ip_address, client_user_agent, fbp, fbc, ttclid, ttp, gclid, gbraid, wbraid, sc_click_id, sc_cookie1. Send plain values: TrackFlow hashes them the way each platform requires. SHA-256 values are passed through.')],
                            ['custom_data', tr('value and currency (value is required for Purchase), order_id, content_ids, content_name, content_type, contents, num_items, search_string, and your own fields.')],
                            ['consent', <>{tx('{0} discards the event.', <code>{'{ "marketing": false }'}</code>)}</>],
                        ]} />
                        <p>{tr('Card numbers, passwords and similar fields are removed on arrival. Do not send them.')}</p>
                    </Section>
                    <Section id="errors" title={tr('Responses and limits')}>
                        <Table head={[tr('Status'), tr('Meaning')]} rows={[['202', tr('Processed. Read status: accepted, duplicate or ignored (with a reason).')], ['400', tr('The body is not valid JSON.')], ['401 / 403', tr('Missing or wrong key, missing permission, or a domain that is not allowed.')], ['404', tr('Unknown website or event.')], ['413', tr('Larger than {0} KB.', limits.payload_kb)], ['422', tr('Validation failed; errors names the fields.')], ['429', tr('Too many requests. Limits per minute: {0} per visitor address, {1} per key. Wait for Retry-After.', limits.browser_per_ip, limits.server_per_key)]]} />
                    </Section>
                    <Section id="webhooks" title={tr('Webhook signatures')}>
                        <p>{tx('With a signing secret set, custom webhooks carry {0} and {1}. Verify them before trusting the body:', <code>X-TrackFlow-Timestamp</code>, <code>X-TrackFlow-Signature</code>)}</p>
                        <Code>{`$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);\n$valid = hash_equals($expected, $signature) && abs(time() - (int) $timestamp) < 300;`}</Code>
                    </Section>
                </div>
                <nav aria-label={tr('On this page')} className="hidden lg:block"><ul className="sticky top-8 space-y-2 text-sm">{SECTIONS.map(([id, label]) => <li key={id}><a href={`#${id}`} className="text-muted hover:text-ink">{label}</a></li>)}</ul></nav>
            </div>
        </>
    );
}
