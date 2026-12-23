import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Card, Confirm, EmptyState, Field, Notice, PageHeader, Pagination, Toggle } from '@/components/ui';
import { dateTime } from '@/lib';
import type { Json, Page } from '@/types';

type Access = { mode: 'public' | 'lan' | 'allowlist'; forced_mode: string | null; ip_allowlist: string[]; access_key_enabled: boolean; access_key_last_four: string | null; accept_website_secret: boolean; accept_api_keys: boolean; your_ip: string };
type Audit = { id: number; action: string; subject: string; website: string | null; ip: string | null; user: string | null; changes: Json | null; at: string };
const MODES = { lan: ['LAN only', 'Private network and this computer.'], allowlist: ['IP allowlist', 'Only the addresses you list.'], public: ['Public', 'Anyone who can reach this server.'] } as const;

export default function Settings({ access, system, debugWarning, audit, loginRequired }: { loginRequired: boolean; access: Access; system: Record<string, string>; debugWarning: boolean; audit: Page<Audit> }) {
    const form = useForm({ mode: access.mode, ip_allowlist: access.ip_allowlist, access_key_enabled: access.access_key_enabled, accept_website_secret: access.accept_website_secret, accept_api_keys: access.accept_api_keys });
    const [list, setList] = useState(access.ip_allowlist.join('\n'));
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const { can } = usePage().props.app;
    const errors = form.errors as Record<string, string | undefined>;
    const listError = Object.entries(errors).find(([k]) => k.startsWith('ip_allowlist'))?.[1];
    return (
        <>
            <Head title="Settings" />
            <PageHeader title="Settings" />
            <div className="max-w-3xl space-y-5">
                {debugWarning && <Notice tone="bad">Debug mode is on in production and can reveal secrets in error pages. Set APP_DEBUG=false.</Notice>}
                {access.forced_mode && <Notice tone="warn">TRACKFLOW_DASHBOARD_MODE in .env sets the mode to &ldquo;{access.forced_mode}&rdquo;. The choice below applies once you remove it.</Notice>}
                <form onSubmit={(e) => { e.preventDefault(); form.put('/settings/access', { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() }); }}>
                    <Card title="Dashboard access" description={loginRequired ? `Checked before the login. Your address is ${access.your_ip}.` : `Login is not in use, so this decides who can see and change everything. Your address is ${access.your_ip}.`}>
                        <fieldset><legend className="sr-only">Access mode</legend><div className="grid gap-2 sm:grid-cols-3">{Object.entries(MODES).map(([key, [label, help]]) => <label key={key} className={`rounded-lg border p-3 text-sm ${form.data.mode === key ? 'border-brand bg-brand-soft' : ''}`}><span className="flex items-center gap-2 font-medium"><input type="radio" name="mode" checked={form.data.mode === key} onChange={() => form.setData('mode', key as Access['mode'])} />{label}</span><span className="mt-1 block text-muted">{help}</span></label>)}</div>{errors.mode && <p className="field-error">{errors.mode}</p>}</fieldset>
                        {form.data.mode === 'allowlist' && <Field label="Allowed addresses" className="mt-4" error={listError} help="One IP address or CIDR range per line."><textarea className="input font-mono" rows={4} value={list} placeholder={access.your_ip} onChange={(e) => { setList(e.target.value); form.setData('ip_allowlist', e.target.value.split(/\s+/).filter(Boolean)); }} /></Field>}
                        {form.data.mode === 'public' && !form.data.access_key_enabled && <div className="mt-4"><Notice tone="bad">{loginRequired ? 'The login page is open to the whole internet. Turn on two-factor login for every owner and admin.' : 'Anyone on the internet could read events, change integrations and delete websites. Create an owner account, or require an access key.'}</Notice></div>}
                        <div className="mt-4 divide-y border-t">
                            <div><Toggle label="Require an access key" help={access.access_key_last_four ? `Current key ends in ${access.access_key_last_four}.` : 'Create a key first.'} disabled={!access.access_key_last_four} checked={form.data.access_key_enabled} onChange={(v) => form.setData('access_key_enabled', v)} />{errors.access_key_enabled && <p className="field-error">{errors.access_key_enabled}</p>}{can.own && <div className="pb-3"><Button manage small icon="key" onClick={() => (access.access_key_last_four ? setConfirm(true) : router.post('/settings/access-key', {}, { preserveScroll: true, preserveState: true }))}>{access.access_key_last_four ? 'Replace key' : 'Create key'}</Button></div>}</div>
                            <Toggle label="API accepts website secret keys" checked={form.data.accept_website_secret} onChange={(v) => form.setData('accept_website_secret', v)} />
                            <Toggle label="API accepts API keys" help="Keys with limited permissions, created per website." checked={form.data.accept_api_keys} onChange={(v) => form.setData('accept_api_keys', v)} />
                        </div>
                        <div className="mt-4 flex justify-end">{can.own ? <Button type="submit" variant="primary" busy={form.processing} disabled={!form.isDirty}>Save access settings</Button> : <p className="text-sm text-muted">Only an owner can change these settings.</p>}</div>
                    </Card>
                </form>
                <Card title="System" description="Set in .env. See docs/INSTALLATION.md."><dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">{Object.entries(system).map(([k, v]) => <div key={k} className="contents"><dt className="text-muted">{k}</dt><dd>{v}</dd></div>)}</dl></Card>
            </div>
            <Card title="Audit log" description="Changes made through the dashboard and console." className="mt-5" flush>
                {audit.data.length ? <div className="overflow-x-auto"><table className="table"><thead><tr><th>Action</th><th>Subject</th><th>Details</th><th>Who</th><th>When</th></tr></thead><tbody>{audit.data.map((a) => <tr key={a.id}><td className="font-mono text-xs leading-5">{a.action}</td><td>{a.subject || '—'}{a.website && <span className="block text-xs text-muted">{a.website}</span>}</td><td className="max-w-xs font-mono text-xs break-words text-muted">{a.changes ? JSON.stringify(a.changes) : ''}</td><td className="text-muted">{a.user && <span className="block text-ink">{a.user}</span>}{a.ip ?? 'console'}</td><td className="whitespace-nowrap text-muted">{dateTime(a.at)}</td></tr>)}</tbody></table></div> : <EmptyState icon="list" title="No changes recorded yet" />}
                <Pagination page={audit} />
            </Card>
            <Confirm open={confirm} onClose={() => setConfirm(false)} busy={busy} action="Replace key" title="Replace the access key?" onConfirm={() => router.post('/settings/access-key', {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirm(false); } })}>Everyone else is signed out and needs the new key.</Confirm>
        </>
    );
}
