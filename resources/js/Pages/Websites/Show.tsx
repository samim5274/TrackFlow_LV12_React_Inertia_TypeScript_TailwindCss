import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { EventDrawer, EventTable } from '@/components/events';
import { ByLabel, ByPlatform, EventsOverTime, Kpis } from '@/components/report';
import { Badge, Button, Card, Code, Confirm, CopyButton, EmptyState, Field, Lines, Notice, PageHeader, PlatformTag, Toggle } from '@/components/ui';
import { ago, dateTime } from '@/lib';
import { timezones } from '@/timezones';
import type { EventRow, Report } from '@/types';

type Tracking = { auto_page_view: boolean; spa_tracking: boolean; auto_forms: boolean; auto_clicks: boolean; auto_product_view: boolean; cookies: boolean; consent_mode: 'none' | 'opt_in' | 'opt_out'; bot_filter: boolean; require_verified_domain: boolean; default_phone_country_code: string | null; meta_pixel_bridge: boolean; disabled_events: string[];
    report_in_own_timezone: boolean; healthcare_mode: boolean; allowed_events: string[]; allowed_paths: string[]; allowed_custom_keys: string[]; healthcare_click_ids: boolean;
    excluded_urls: { type: UrlRule; value: string }[]; blocked_keys: string[]; consent_banner: { enabled: boolean; language: 'auto' | 'bn' | 'en'; privacy_url: string | null } };
type UrlRule = 'exact' | 'prefix' | 'contains' | 'wildcard';
const URL_RULES: Record<UrlRule, string> = { exact: 'is exactly', prefix: 'starts with', contains: 'contains', wildcard: 'matches pattern (*)' };
type Domain = { id: number; host: string; include_subdomains: boolean; is_primary: boolean; verification_token: string; verified_at: string | null; verification_method: string | null; last_error: string | null };
type Website = {
    id: number; public_id: string; secret_last_four: string | null; secret_rotated_at: string | null; name: string; url: string; domain: string; description: string | null;
    timezone: string; currency: string; is_active: boolean; last_event_at: string | null;
    attribution_settings: { model: 'last_touch' | 'first_touch'; window_days: number; capture_utm: boolean; capture_click_ids: boolean };
    retention_settings: { events_days: number; pii_days: number; logs_days: number };
    tracking_config: Tracking; domains: Domain[];
    api_keys: { id: number; name: string; last_four: string; abilities: string[]; last_used_at: string | null; expires_at: string | null; usable: boolean }[];
    pixels: { id: number; name: string; external_id: string; mode: string; is_active: boolean; platform: string; integration: string }[];
};
type Props = { website: Website; snippet: string; verificationFile: string; report: Report; recentEvents: EventRow[] };

const TABS = ['Overview', 'Install', 'Domains', 'Tracking', 'Privacy', 'Keys', 'Settings'] as const;
type Tab = (typeof TABS)[number];

export default function Show({ website, snippet, verificationFile, report, recentEvents }: Props) {
    const [tab, setTab] = useState<Tab>(() => TABS.find((t) => t.toLowerCase() === location.hash.slice(1)) ?? (website.last_event_at ? 'Overview' : 'Install'));
    const pick = (next: Tab) => {
        setTab(next);
        history.replaceState(history.state, '', `#${next.toLowerCase()}`);
    };
    return (
        <>
            <Head title={website.name} />
            <PageHeader title={website.name} description={<a href={website.url} target="_blank" rel="noreferrer noopener" className="hover:underline">{website.domain}</a>}
                actions={<>{website.is_active ? <Badge tone="good" icon="check">Active</Badge> : <Badge icon="minus">Inactive</Badge>}<Button manage small onClick={() => router.post(`/websites/${website.id}/toggle`, {}, { preserveScroll: true, preserveState: true })}>{website.is_active ? 'Deactivate' : 'Activate'}</Button></>} />
            <div role="tablist" aria-label="Website sections" className="mb-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b"
                onKeyDown={(e) => {
                    const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                    if (!step) return;
                    const next = TABS[(TABS.indexOf(tab) + step + TABS.length) % TABS.length];
                    pick(next);
                    document.getElementById(`tab-${next}`)?.focus();
                }}>
                {TABS.map((t) => <button key={t} id={`tab-${t}`} role="tab" aria-selected={tab === t} aria-controls="panel" tabIndex={tab === t ? 0 : -1} onClick={() => pick(t)} className={`-mb-px border-b-2 px-3 py-2.5 text-sm whitespace-nowrap ${tab === t ? 'border-brand font-medium text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{t}</button>)}
            </div>
            <div id="panel" role="tabpanel" aria-labelledby={`tab-${tab}`}>
                {tab === 'Overview' && <Overview website={website} report={report} events={recentEvents} />}
                {tab === 'Install' && <Install website={website} snippet={snippet} />}
                {tab === 'Domains' && <Domains website={website} file={verificationFile} />}
                {tab === 'Tracking' && <Settings website={website} section="tracking" />}
                {tab === 'Privacy' && <Settings website={website} section="privacy" />}
                {tab === 'Keys' && <Keys website={website} />}
                {tab === 'Settings' && <><Settings website={website} section="general" /><Danger website={website} /></>}
            </div>
        </>
    );
}

function Overview({ website, report, events }: { website: Website; report: Report; events: EventRow[] }) {
    const [open, setOpen] = useState<string | null>(null);
    return (
        <div className="space-y-5">
            <p className="text-sm text-muted">Last 7 days</p>
            <Kpis report={report} />
            <div className="grid gap-5 lg:grid-cols-3"><EventsOverTime report={report} className="min-w-0 lg:col-span-2" /><ByLabel title="Event types" head="Event" rows={report.by_event} /></div>
            <div className="grid gap-5 lg:grid-cols-2">
                <ByPlatform report={report} />
                <Card title="Pixels" description="Destinations that receive this website's events" actions={<Link href="/pixels" className="text-sm font-medium text-brand hover:underline">Manage</Link>}>
                    {website.pixels.length ? <ul className="divide-y text-sm">{website.pixels.map((p) => (
                        <li key={p.id} className="flex items-center justify-between gap-3 py-2.5"><span className="min-w-0"><span className="block truncate font-medium">{p.name}</span><span className="text-muted"><PlatformTag platform={p.platform} /></span></span><span className="flex gap-1.5">{p.mode === 'test' && <Badge tone="warn">Test mode</Badge>}{p.is_active ? <Badge tone="good" icon="check">On</Badge> : <Badge icon="minus">Off</Badge>}</span></li>
                    ))}</ul> : <EmptyState icon="key" title="No pixel assigned">Events are stored but not sent anywhere until you assign one.</EmptyState>}
                </Card>
            </div>
            <Card title="Recent events" flush actions={<Link href={`/logs?website_id=${website.id}`} className="text-sm font-medium text-brand hover:underline">All events</Link>}>
                {events.length ? <EventTable events={events} onOpen={setOpen} /> : <EmptyState icon="bolt" title="No events yet">Install the snippet, then open the website in a browser.</EmptyState>}
            </Card>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
        </div>
    );
}

function Install({ website, snippet }: { website: Website; snippet: string }) {
    return (
        <div className="max-w-3xl space-y-5">
            {website.last_event_at
                ? <Notice tone="good">Receiving events. The last one arrived {ago(website.last_event_at)}.</Notice>
                : <Notice tone="warn">No event received yet. After installing, open {website.domain} in a browser and reload this page.</Notice>}
            <Card title="1. Add the snippet" description="Paste it inside <head> on every page. It loads without blocking the page."><Code>{snippet}</Code></Card>
            <Card title="2. Track what matters" description="Page views are automatic. Call the API for everything else.">
                <Code>{`TrackFlow.track('Purchase', {\n    value: 1499.00,\n    currency: '${website.currency}',\n    order_id: 'ORDER-1001',\n    contents: [{ id: 'SKU-1', quantity: 1, item_price: 1499.00 }]\n}, { event_id: 'ORDER-1001' });`}</Code>
                <p className="mt-3 text-sm text-muted">Without writing code, add <code>data-tf-event="AddToCart"</code> to a button or create a <Link href={`/rules?website_id=${website.id}`} className="text-brand hover:underline">tracking rule</Link>.</p>
            </Card>
            <Card title="3. Confirm from your server" description="Recommended for purchases. Use the same event_id as the browser: the copy that arrives second is ignored.">
                <Code>{`curl -X POST ${snippet.match(/src="(.+)\/tracker\.js"/)?.[1] ?? ''}/api/v1/events \\\n  -H "Authorization: Bearer YOUR_SECRET_KEY" \\\n  -H "Content-Type: application/json" \\\n  -d '{"event_name":"Purchase","event_id":"ORDER-1001","event_source_url":"${website.url}","user_data":{"email":"buyer@example.com"},"custom_data":{"value":1499,"currency":"${website.currency}"}}'`}</Code>
            </Card>
        </div>
    );
}

function Domains({ website, file }: { website: Website; file: string }) {
    const { can } = usePage().props.app;
    const form = useForm({ host: '', include_subdomains: false });
    const [busy, setBusy] = useState<number | null>(null);
    return (
        <div className="max-w-3xl space-y-5">
            <Card title="Allowed domains" description="The browser endpoint refuses events from any other domain.">
                <ul className="divide-y">
                    {website.domains.map((d) => (
                        <li key={d.id} className="py-4 first:pt-0">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <span className="flex flex-wrap items-center gap-2 text-sm font-medium">{d.host}{d.is_primary && <Badge>Main</Badge>}{d.include_subdomains && <Badge>+ subdomains</Badge>}{d.verified_at ? <Badge tone="good" icon="check">Verified by {d.verification_method}</Badge> : <Badge>Not verified</Badge>}</span>
                                <span className="flex gap-2">
                                    <Button manage small icon="refresh" busy={busy === d.id} onClick={() => router.post(`/websites/${website.id}/domains/${d.id}/verify`, {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(d.id), onFinish: () => setBusy(null) })}>{d.verified_at ? 'Check again' : 'Verify'}</Button>
                                    {!d.is_primary && <Button manage small variant="ghost" onClick={() => router.delete(`/websites/${website.id}/domains/${d.id}`, { preserveScroll: true, preserveState: true })}>Remove</Button>}
                                </span>
                            </div>
                            {d.last_error && <p className="field-error">{d.last_error}</p>}
                            {!d.verified_at && (
                                <details className="mt-2 text-sm"><summary className="text-muted">How to verify ownership</summary>
                                    <div className="mt-3 space-y-3"><p>Do one of these, then choose Verify.</p>
                                        <p>Add a DNS TXT record on {d.host}:</p><Code>{`trackflow-verification=${d.verification_token}`}</Code>
                                        <p>Or publish this text at <code className="break-all">https://{d.host}{file}</code>:</p><Code>{d.verification_token}</Code>
                                        <p>Or add this to the home page:</p><Code>{`<meta name="trackflow-verification" content="${d.verification_token}">`}</Code></div>
                                </details>
                            )}
                        </li>
                    ))}
                </ul>
                {can.manage && <form className="mt-4 flex flex-wrap items-end gap-3 border-t pt-5" onSubmit={(e) => { e.preventDefault(); form.post(`/websites/${website.id}/domains`, { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() }); }}>
                    <Field label="Add a domain" error={form.errors.host} className="min-w-60 flex-1"><input className="input" required placeholder="checkout.example.com" value={form.data.host} onChange={(e) => form.setData('host', e.target.value)} /></Field>
                    <label className="flex min-h-[38px] items-center gap-2 text-sm"><input type="checkbox" checked={form.data.include_subdomains} onChange={(e) => form.setData('include_subdomains', e.target.checked)} />Include subdomains</label>
                    <Button type="submit" busy={form.processing}>Add domain</Button>
                </form>}
            </Card>
        </div>
    );
}

const Group = ({ title, description, children }: { title: string; description?: string; children: ReactNode }) => <Card title={title} description={description}>{children}</Card>;

function Settings({ website, section }: { website: Website; section: 'general' | 'tracking' | 'privacy' }) {
    const form = useForm({
        name: website.name, url: website.url, description: website.description ?? '', timezone: website.timezone, currency: website.currency,
        attribution_settings: website.attribution_settings, retention_settings: website.retention_settings, tracking_config: website.tracking_config,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const t = form.data.tracking_config;
    const set = <K extends keyof Tracking>(key: K, value: Tracking[K]) => form.setData('tracking_config', { ...t, [key]: value });
    const listError = (key: string) => Object.entries(errors).find(([k]) => k.startsWith(`tracking_config.${key}`))?.[1];
    const days = (key: 'events_days' | 'pii_days' | 'logs_days', label: string, help: string) => (
        <Field label={label} help={help} error={errors[`retention_settings.${key}`]}><input type="number" min={1} max={3650} required className="input" value={form.data.retention_settings[key]} onChange={(e) => form.setData('retention_settings', { ...form.data.retention_settings, [key]: Number(e.target.value) })} /></Field>
    );
    return (
        <form className="max-w-3xl space-y-5" onSubmit={(e) => { e.preventDefault(); form.put(`/websites/${website.id}`, { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() }); }}>
            <fieldset disabled={!usePage().props.app.can.manage} className="min-w-0 space-y-5">
            {section === 'general' ? (
                <>
                    <Group title="General"><div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Name" error={errors.name}><input className="input" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                        <Field label="URL" error={errors.url}><input className="input" required value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} /></Field>
                        <Field label="Timezone" error={errors.timezone}><select className="input" value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value)}>{timezones(website.timezone).map((z) => <option key={z}>{z}</option>)}</select></Field>
                        <Field label="Default currency" help="Used when an event has a value but no currency." error={errors.currency}><input className="input" required maxLength={3} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value.toUpperCase())} /></Field>
                        <Field label="Description" optional error={errors.description} className="sm:col-span-2"><textarea className="input" rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    </div></Group>
                    <Group title="Reports"><Toggle label="Use this website's timezone in its reports" help="Off: days follow the installation's reporting timezone. Totals whose events were already deleted keep their old day boundaries." checked={t.report_in_own_timezone} onChange={(v) => set('report_in_own_timezone', v)} /></Group>
                    <Group title="Data retention" description="Applied every night."><div className="grid gap-4 sm:grid-cols-3">
                        {days('events_days', 'Events, days', 'Daily totals are kept.')}{days('pii_days', 'Identities, days', 'Email, phone, IP and click IDs. Replaying needs them.')}{days('logs_days', 'Logs, days', 'Processing history.')}
                    </div></Group>
                </>
            ) : section === 'privacy' ? (
                <Privacy t={t} set={set} errors={errors} listError={listError} />
            ) : (
                <>
                    {t.healthcare_mode && <Notice tone="warn">Healthcare privacy mode is on. It overrides consent, cookies, form, click and product tracking, and the Meta Pixel bridge on this tab.</Notice>}
                    <Group title="Automatic tracking" description="Applies within a minute, with no change to the snippet."><div className="divide-y">
                        <Toggle label="Page views" checked={t.auto_page_view} onChange={(v) => set('auto_page_view', v)} />
                        <Toggle label="Single-page app navigation" help="Counts a page view when the URL changes without a reload." checked={t.spa_tracking} onChange={(v) => set('spa_tracking', v)} />
                        <Toggle label="Product views" help="Sends ViewContent when the page publishes structured product data." checked={t.auto_product_view} onChange={(v) => set('auto_product_view', v)} />
                        <Toggle label="Form submissions" help="Sends FormSubmit with the form's ID and name. Field values are never read." checked={t.auto_forms} onChange={(v) => set('auto_forms', v)} />
                        <Toggle label="Button clicks" help="Sends ButtonClick with the button's text and ID." checked={t.auto_clicks} onChange={(v) => set('auto_clicks', v)} />
                    </div></Group>
                    <Group title="Privacy and quality"><div className="space-y-4">
                        <Field label="Consent" error={errors['tracking_config.consent_mode']} help="Your consent banner reports the choice with TrackFlow.consent('granted') or TrackFlow.consent('denied').">
                            <select className="input" value={t.consent_mode} onChange={(e) => set('consent_mode', e.target.value as Tracking['consent_mode'])}>
                                <option value="none">Not managed here — send unless denied</option><option value="opt_out">Opt-out — send until the visitor declines</option><option value="opt_in">Opt-in — send only after the visitor agrees</option>
                            </select>
                        </Field>
                        <div className="divide-y border-t">
                            <Toggle label="First-party cookies" help="Remember the visitor, session and campaign." checked={t.cookies} onChange={(v) => set('cookies', v)} />
                            <Toggle label="Filter bots" checked={t.bot_filter} onChange={(v) => set('bot_filter', v)} />
                            <Toggle label="Accept verified domains only" help="Verify a domain first, or browser events stop." checked={t.require_verified_domain} onChange={(v) => set('require_verified_domain', v)} />
                            <Toggle label="Also fire the Meta Pixel on the page" help="If the page already loads fbq, TrackFlow calls it with the same event ID. Turn off your own fbq('track') calls to avoid sending twice." checked={t.meta_pixel_bridge} onChange={(v) => set('meta_pixel_bridge', v)} />
                        </div>
                        <Field label="Phone country code" optional error={errors['tracking_config.default_phone_country_code']} help="Digits only, such as 880. Added to phone numbers written without one, so platforms can match them." className="max-w-xs"><input className="input" inputMode="numeric" value={t.default_phone_country_code ?? ''} onChange={(e) => set('default_phone_country_code', e.target.value || null)} /></Field>
                    </div></Group>
                    <Group title="Attribution" description="Which visit's campaign and click ID are attached to later events."><div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Model"><select className="input" value={form.data.attribution_settings.model} onChange={(e) => form.setData('attribution_settings', { ...form.data.attribution_settings, model: e.target.value as 'last_touch' })}><option value="last_touch">Last touch</option><option value="first_touch">First touch</option></select></Field>
                        <Field label="Window, days" error={errors['attribution_settings.window_days']}><input type="number" min={1} max={390} className="input" value={form.data.attribution_settings.window_days} onChange={(e) => form.setData('attribution_settings', { ...form.data.attribution_settings, window_days: Number(e.target.value) })} /></Field>
                    </div><div className="mt-3 divide-y border-t">
                        <Toggle label="Collect UTM parameters" checked={form.data.attribution_settings.capture_utm} onChange={(v) => form.setData('attribution_settings', { ...form.data.attribution_settings, capture_utm: v })} />
                        <Toggle label="Collect ad click IDs" help="fbclid, gclid, gbraid, wbraid, ttclid and ScCid." checked={form.data.attribution_settings.capture_click_ids} onChange={(v) => form.setData('attribution_settings', { ...form.data.attribution_settings, capture_click_ids: v })} />
                    </div></Group>
                </>
            )}
            </fieldset>
            {Object.keys(errors).length > 0 && <Notice tone="bad">Not saved. Check the highlighted fields{Object.keys(errors).some((k) => section === 'general' ? k.startsWith('tracking') || k.startsWith('attribution') : !k.startsWith('tracking') && !k.startsWith('attribution')) ? ', including those on the other settings tab' : ''}.</Notice>}
            <div className="sticky bottom-0 -mx-1 flex justify-end gap-2 bg-plane/90 px-1 py-3"><Button type="submit" variant="primary" busy={form.processing} disabled={!form.isDirty}>Save changes</Button></div>
        </form>
    );
}

type SetTracking = <K extends keyof Tracking>(key: K, value: Tracking[K]) => void;

function Privacy({ t, set, errors, listError }: { t: Tracking; set: SetTracking; errors: Record<string, string | undefined>; listError: (key: string) => string | undefined }) {
    const rules = (next: Tracking['excluded_urls']) => set('excluded_urls', next);
    const banner = (x: Partial<Tracking['consent_banner']>) => set('consent_banner', { ...t.consent_banner, ...x });
    return (
        <>
            <Group title="Healthcare privacy mode" description="Recommended for hospitals, clinics, pharmacies and labs. Enforced in the browser and on this server.">
                <Toggle label="Healthcare privacy mode" help="Sends nothing without consent and never stores email, phone, name, date of birth or any other identity. Page addresses are cut to the domain; titles, referrers and URL parameters are dropped." checked={t.healthcare_mode} onChange={(v) => set('healthcare_mode', v)} />
                {t.healthcare_mode && <div className="mt-3 space-y-4 border-t pt-4">
                    <Field label="Allowed events" help="One per line. Every other event is refused." error={listError('allowed_events')}><Lines value={t.allowed_events} onChange={(v) => set('allowed_events', v)} /></Field>
                    <Field label="Paths to keep" optional help="One per line, such as /about or /branches/*. On other pages only the domain is stored. Do not list pages that reveal a condition or a doctor." error={listError('allowed_paths')}><Lines value={t.allowed_paths} onChange={(v) => set('allowed_paths', v)} /></Field>
                    <Field label="Custom data to keep" optional help="Parameter names, one per line, such as value or currency." error={listError('allowed_custom_keys')}><Lines value={t.allowed_custom_keys} onChange={(v) => set('allowed_custom_keys', v)} /></Field>
                    <Toggle label="Collect ad click IDs" help="Links a visitor to the ad they clicked. Ask your legal adviser before you turn this on." checked={t.healthcare_click_ids} onChange={(v) => set('healthcare_click_ids', v)} />
                    <Notice>If a platform refuses health-related events, they stay refused. TrackFlow does not rename or disguise them. Events stored before you turned this on are cleaned again before they are sent.</Notice>
                </div>}
            </Group>
            <Group title="Pages that are never tracked" description="The snippet sends nothing from these pages, and the server refuses them too. Visitors can find these patterns in the browser, so do not put secrets in them.">
                <div className="space-y-2">
                    {t.excluded_urls.map((rule, i) => {
                        const change = (x: Partial<typeof rule>) => rules(t.excluded_urls.map((o, j) => (j === i ? { ...o, ...x } : o)));
                        return <div key={i}><div className="flex flex-wrap gap-2"><select aria-label="Condition" className="input w-auto" value={rule.type} onChange={(e) => change({ type: e.target.value as UrlRule })}>{Object.entries(URL_RULES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select><input aria-label="URL or path" className="input w-auto min-w-40 flex-1 font-mono" required placeholder={rule.type === 'wildcard' ? '/reports/*/print' : '/patient'} value={rule.value} onChange={(e) => change({ value: e.target.value })} /><Button variant="ghost" onClick={() => rules(t.excluded_urls.filter((_, j) => j !== i))}>Remove</Button></div>{listError(`excluded_urls.${i}.`) && <p className="field-error">{listError(`excluded_urls.${i}.`)}</p>}</div>;
                    })}
                    <Button small icon="plus" onClick={() => rules([...t.excluded_urls, { type: 'prefix', value: '' }])}>Add page</Button>
                </div>
            </Group>
            <Group title="Blocked data" description="Passwords, card numbers, national IDs, patient, disease, diagnosis, doctor and prescription fields are always removed.">
                <Field label="Also remove these fields" optional help="Parameter names, one per line." error={listError('blocked_keys')}><Lines value={t.blocked_keys} onChange={(v) => set('blocked_keys', v)} /></Field>
            </Group>
            <Group title="Consent banner" description="Optional. Leave it off if the website already has one.">
                <Toggle label="Show TrackFlow's banner" help="Asks once, with equal Accept and Reject buttons. Visitors can change their answer with the small button it leaves, or with any element that has data-tf-consent." checked={t.consent_banner.enabled} onChange={(v) => banner({ enabled: v })} />
                {t.consent_banner.enabled && <div className="mt-3 grid gap-4 border-t pt-4 sm:grid-cols-2">
                    <Field label="Language" error={errors['tracking_config.consent_banner.language']}><select className="input" value={t.consent_banner.language} onChange={(e) => banner({ language: e.target.value as 'auto' })}><option value="auto">Same as the page</option><option value="bn">বাংলা</option><option value="en">English</option></select></Field>
                    <Field label="Privacy policy URL" optional error={errors['tracking_config.consent_banner.privacy_url']}><input className="input" type="url" value={t.consent_banner.privacy_url ?? ''} onChange={(e) => banner({ privacy_url: e.target.value || null })} /></Field>
                    {t.consent_mode !== 'opt_in' && !t.healthcare_mode && <div className="sm:col-span-2"><Notice tone="warn">Events are sent before the visitor answers. Choose Opt-in on the Tracking tab to wait for an answer.</Notice></div>}
                </div>}
            </Group>
        </>
    );
}

const ABILITIES: Record<string, string> = { 'events:write': 'Send events', 'events:read': 'Read event status', 'stats:read': 'Read statistics' };

function Keys({ website }: { website: Website }) {
    const [confirm, setConfirm] = useState<'public' | 'secret' | number | null>(null);
    const [busy, setBusy] = useState(false);
    const { can } = usePage().props.app;
    const form = useForm({ name: '', abilities: ['events:write'], expires_at: '' });
    const done = { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirm(null); } };
    return (
        <div className="max-w-3xl space-y-5">
            <Card title="Website identifiers">
                <dl className="divide-y text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 pb-4"><div className="min-w-0"><dt className="font-medium">Public ID</dt><dd className="font-mono text-xs break-all text-muted">{website.public_id}</dd><dd className="mt-1 text-muted">Appears in the snippet. It is not a secret.</dd></div><span className="flex gap-2"><CopyButton value={website.public_id} /><Button manage small onClick={() => setConfirm('public')}>Regenerate</Button></span></div>
                    <div className="flex flex-wrap items-center justify-between gap-3 pt-4"><div><dt className="font-medium">Secret key</dt><dd className="font-mono text-xs text-muted">••••••••{website.secret_last_four}</dd><dd className="mt-1 text-muted">For your server only. Only a hash is stored{website.secret_rotated_at && `; created ${dateTime(website.secret_rotated_at)}`}.</dd></div><Button manage small onClick={() => setConfirm('secret')}>Regenerate</Button></div>
                </dl>
            </Card>
            <Card title="API keys" description="Separate keys for each system, so you can revoke one without touching the others.">
                {website.api_keys.length > 0 && <ul className="mb-5 divide-y text-sm">{website.api_keys.map((k) => (
                    <li key={k.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><div><p className="font-medium">{k.name} <span className="font-mono text-xs font-normal text-muted">••••{k.last_four}</span></p><p className="text-muted">{k.abilities.map((a) => ABILITIES[a] ?? a).join(', ')} · used {ago(k.last_used_at)}{k.expires_at && ` · expires ${dateTime(k.expires_at)}`}</p></div>{k.usable ? <Button manage small onClick={() => setConfirm(k.id)}>Revoke</Button> : <Badge>Revoked or expired</Badge>}</li>
                ))}</ul>}
                {can.manage && <form className="space-y-4 border-t pt-5" onSubmit={(e) => { e.preventDefault(); form.post(`/websites/${website.id}/api-keys`, { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() }); }}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Key name" error={form.errors.name}><input className="input" required placeholder="Shop backend" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                        <Field label="Expires" optional error={form.errors.expires_at}><input type="date" className="input" value={form.data.expires_at} onChange={(e) => form.setData('expires_at', e.target.value)} /></Field>
                    </div>
                    <fieldset><legend className="label">Permissions</legend><div className="flex flex-wrap gap-x-5 gap-y-2 text-sm">{Object.entries(ABILITIES).map(([key, label]) => <label key={key} className="flex items-center gap-2"><input type="checkbox" checked={form.data.abilities.includes(key)} onChange={(e) => form.setData('abilities', e.target.checked ? [...form.data.abilities, key] : form.data.abilities.filter((a) => a !== key))} />{label}</label>)}</div>{form.errors.abilities && <p className="field-error">{form.errors.abilities}</p>}</fieldset>
                    <Button type="submit" busy={form.processing}>Create key</Button>
                </form>}
            </Card>
            <Confirm open={confirm === 'public'} onClose={() => setConfirm(null)} busy={busy} action="Regenerate" title="Replace the public ID?" onConfirm={() => router.post(`/websites/${website.id}/public-id`, {}, done)}>Tracking stops at once on every page that still has the old snippet.</Confirm>
            <Confirm open={confirm === 'secret'} onClose={() => setConfirm(null)} busy={busy} action="Regenerate" title="Replace the secret key?" onConfirm={() => router.post(`/websites/${website.id}/secret`, {}, done)}>Servers that use the old key are refused at once.</Confirm>
            <Confirm open={typeof confirm === 'number'} onClose={() => setConfirm(null)} busy={busy} action="Revoke" title="Revoke this key?" onConfirm={() => router.delete(`/websites/${website.id}/api-keys/${confirm}`, done)}>Requests that use it are refused at once. This cannot be undone.</Confirm>
        </div>
    );
}

function Danger({ website }: { website: Website }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ confirm: '' });
    return (
        <Card title="Delete website" className="mt-5 max-w-3xl" description="Removes the website with all of its events, rules, mappings and keys. Pixels and integrations are kept." actions={<Button manage className="text-bad" onClick={() => setOpen(true)}>Delete website</Button>}>
            <Confirm open={open} onClose={() => setOpen(false)} title={`Delete ${website.name}?`} busy={form.processing} disabled={form.data.confirm !== website.domain} onConfirm={() => form.delete(`/websites/${website.id}`)}>
                <p className="mb-4">This cannot be undone.</p>
                <Field label={`Type ${website.domain} to confirm`} error={form.errors.confirm}><input className="input" autoComplete="off" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} /></Field>
            </Confirm>
        </Card>
    );
}
