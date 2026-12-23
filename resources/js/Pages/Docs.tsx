import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { FilterSelect } from '@/components/filters';
import { Card, Code, PageHeader } from '@/components/ui';

type Site = { id: number; name: string; public_id: string; url: string | null };
type Props = { baseUrl: string; sites: Site[]; limits: { payload_kb: number; batch: number; browser_per_ip: number; server_per_key: number }; eventNames: string[] };
const SECTIONS = [['sdk', 'JavaScript SDK'], ['send', 'Send events'], ['status', 'Read event status'], ['stats', 'Read statistics'], ['fields', 'Event fields'], ['errors', 'Responses and limits'], ['webhooks', 'Webhook signatures']];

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
            <Head title="API documentation" />
            <PageHeader title="API documentation" description="Examples use the website you choose. Secret keys are never filled in." actions={sites.length > 0 && <FilterSelect label="Example website" value={siteId} onChange={(v) => setSiteId(Number(v))} options={sites.map((s) => ({ value: s.id, label: s.name }))} />} />
            <div className="grid gap-8 lg:grid-cols-[1fr_11rem]">
                <div className="min-w-0 space-y-5">
                    <Section id="sdk" title="JavaScript SDK">
                        <p>Add this inside <code>&lt;head&gt;</code>:</p>
                        <Code>{`<script src="${baseUrl}/tracker.js" data-site-id="${publicId}" async></script>`}</Code>
                        <Table head={['Method', 'What it does']} rows={[
                            ['track(name, data, options)', <>Sends an event and returns its ID. Pass <code>options.event_id</code> to set the ID yourself.</>],
                            ['pageView(data)', 'Sends PageView. Only needed when automatic page views are off.'],
                            ['identify(userData)', 'Adds email, phone, name or your own user ID to later events. null clears it. Kept in memory only.'],
                            ['consent(status)', <><code>'granted'</code>, <code>'denied'</code>, or <code>{'{ marketing, analytics }'}</code>. Remembered for 180 days. Denied clears tracking cookies.</>],
                            ['setConfig(config)', <>Overrides for this page: <code>page_view</code>, <code>spa</code>, <code>forms</code>, <code>clicks</code>, <code>product_view</code>, <code>currency</code>, <code>debug</code>.</>],
                        ]} />
                        <p>The script loads asynchronously. To call it before it is ready, queue the call:</p>
                        <Code>{`window.TrackFlow = window.TrackFlow || [];\nTrackFlow.push(['consent', 'granted']);\nTrackFlow.push(['identify', { email: 'buyer@example.com', external_id: 'customer-42' }]);\nTrackFlow.push(['track', 'Lead', { value: 25, currency: 'USD' }]);`}</Code>
                        <p>Or mark up an element. Every <code>data-tf-*</code> attribute becomes a parameter; <code>data-tf-ignore</code> excludes an area.</p>
                        <Code>{`<button data-tf-event="AddToCart" data-tf-value="1499" data-tf-currency="BDT">Add to cart</button>`}</Code>
                    </Section>
                    <Section id="send" title="Send events">
                        <Endpoint method="POST" path={`${baseUrl}/api/v1/events`} />
                        <p>Call it from your server with the website&rsquo;s secret key, or an API key that may send events. The key decides which website the event belongs to.</p>
                        <Code>{`curl -X POST ${baseUrl}/api/v1/events \\\n  -H "Authorization: Bearer YOUR_SECRET_KEY" \\\n  -H "Content-Type: application/json" \\\n  -d '{\n    "event_name": "Purchase",\n    "event_id": "ORDER-1001",\n    "event_source_url": "${url}",\n    "user_data": {\n      "email": "buyer@example.com",\n      "phone": "+8801712345678",\n      "client_ip_address": "203.0.113.7",\n      "client_user_agent": "Mozilla/5.0 ..."\n    },\n    "custom_data": { "value": 1499, "currency": "BDT", "order_id": "ORDER-1001" },\n    "consent": { "marketing": true }\n  }'`}</Code>
                        <p>Response, 202:</p><Code copy={false}>{`{ "accepted": true, "duplicate": false, "event_id": "ORDER-1001", "status": "accepted" }`}</Code>
                        <p>For up to {limits.batch} events at once, send <code>{'{ "events": [ … ] }'}</code>. The answer then has one entry per event under <code>results</code>.</p>
                        <p><strong>Deduplication.</strong> Events are unique by website, event name and event ID. Give the browser and server copies the same ID: the first is processed and the second answers <code>duplicate</code>.</p>
                    </Section>
                    <Section id="status" title="Read event status"><Endpoint method="GET" path={`${baseUrl}/api/v1/events/{event_id}`} /><Code copy={false}>{`{ "data": [ {\n  "event_id": "ORDER-1001", "event_name": "Purchase", "status": "delivered", "source": "server",\n  "received_at": "2026-12-23T10:00:00+00:00", "completed_at": "2026-12-23T10:00:01+00:00",\n  "deliveries": [ { "platform": "meta", "status": "delivered", "attempts": 1, "delivered_at": "2026-12-23T10:00:01+00:00", "error": null } ]\n} ] }`}</Code></Section>
                    <Section id="stats" title="Read statistics"><Endpoint method="GET" path={`${baseUrl}/api/v1/stats?from=2026-12-01&to=2026-12-31`} /><p>Totals, days, platforms and event types for the key&rsquo;s website, over at most 366 days.</p></Section>
                    <Section id="fields" title="Event fields">
                        <Table head={['Field', 'Rule']} rows={[
                            ['event_name', `Required, up to 50 characters. Standard names: ${eventNames.join(', ')}. Any other name is a custom event.`],
                            ['event_id', 'Required, up to 128 characters without spaces.'],
                            ['event_time', 'Unix seconds. Now if omitted; at most 7 days old.'],
                            ['event_source_url', 'Page URL. Meta, TikTok and Snapchat need it for website events.'],
                            ['action_source', 'website (default), app, phone_call, physical_store, email, chat, system_generated, business_messaging or other.'],
                            ['user_data', 'email, phone, first_name, last_name, gender, date_of_birth, city, state, zip, country, external_id, client_ip_address, client_user_agent, fbp, fbc, ttclid, ttp, gclid, gbraid, wbraid, sc_click_id, sc_cookie1. Send plain values: TrackFlow hashes them the way each platform requires. SHA-256 values are passed through.'],
                            ['custom_data', 'value and currency (value is required for Purchase), order_id, content_ids, content_name, content_type, contents, num_items, search_string, and your own fields.'],
                            ['consent', <><code>{'{ "marketing": false }'}</code> discards the event.</>],
                        ]} />
                        <p>Card numbers, passwords and similar fields are removed on arrival. Do not send them.</p>
                    </Section>
                    <Section id="errors" title="Responses and limits">
                        <Table head={['Status', 'Meaning']} rows={[['202', 'Processed. Read status: accepted, duplicate or ignored (with a reason).'], ['400', 'The body is not valid JSON.'], ['401 / 403', 'Missing or wrong key, missing permission, or a domain that is not allowed.'], ['404', 'Unknown website or event.'], ['413', `Larger than ${limits.payload_kb} KB.`], ['422', 'Validation failed; errors names the fields.'], ['429', `Too many requests. Limits per minute: ${limits.browser_per_ip} per visitor address, ${limits.server_per_key} per key. Wait for Retry-After.`]]} />
                    </Section>
                    <Section id="webhooks" title="Webhook signatures">
                        <p>With a signing secret set, custom webhooks carry <code>X-TrackFlow-Timestamp</code> and <code>X-TrackFlow-Signature</code>. Verify them before trusting the body:</p>
                        <Code>{`$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);\n$valid = hash_equals($expected, $signature) && abs(time() - (int) $timestamp) < 300;`}</Code>
                    </Section>
                </div>
                <nav aria-label="On this page" className="hidden lg:block"><ul className="sticky top-8 space-y-2 text-sm">{SECTIONS.map(([id, label]) => <li key={id}><a href={`#${id}`} className="text-muted hover:text-ink">{label}</a></li>)}</ul></nav>
            </div>
        </>
    );
}
