import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge, Button, Card, Code, Confirm, EmptyState, Field, Lines, Notice, PageHeader, Pagination, Toggle } from '@/components/ui';
import { ago, dateTime } from '@/lib';
import type { Json, Page } from '@/types';
import { tr, tx } from '@/i18n';

type Access = { mode: 'public' | 'lan' | 'allowlist'; forced_mode: string | null; ip_allowlist: string[]; access_key_enabled: boolean; access_key_last_four: string | null; accept_website_secret: boolean; accept_api_keys: boolean; your_ip: string };
type Audit = { id: number; action: string; subject: string; website: string | null; ip: string | null; user: string | null; changes: Json | null; at: string };
type AlertSettings = { enabled: boolean; emails: string[]; webhook_host: string | null; cooldown_hours: number; failure_rate: number; quiet_hours: number; mail_ready: boolean; open: { message: string; since: string }[] };
type Backup = { enabled: boolean; days: number; succeeded_at: string | null; file: string | null; bytes: number | null; error: string | null };
const MODES = { lan: [tr('LAN only'), tr('Private network and this computer.')], allowlist: [tr('IP allowlist'), tr('Only the addresses you list.')], public: [tr('Public'), tr('Anyone who can reach this server.')] } as const;

export default function Settings({ access, system, debugWarning, audit, loginRequired, alerts, backup }: { loginRequired: boolean; alerts: AlertSettings; backup: Backup; access: Access; system: Record<string, string>; debugWarning: boolean; audit: Page<Audit> }) {
    const form = useForm({ mode: access.mode, ip_allowlist: access.ip_allowlist, access_key_enabled: access.access_key_enabled, accept_website_secret: access.accept_website_secret, accept_api_keys: access.accept_api_keys });
    const [list, setList] = useState(access.ip_allowlist.join('\n'));
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const { can } = usePage().props.app;
    const errors = form.errors as Record<string, string | undefined>;
    const listError = Object.entries(errors).find(([k]) => k.startsWith('ip_allowlist'))?.[1];
    return (
        <>
            <Head title={tr('Settings')} />
            <PageHeader title={tr('Settings')} />
            <div className="max-w-3xl space-y-5">
                {debugWarning && <Notice tone="bad">{tr('Debug mode is on in production and can reveal secrets in error pages. Set APP_DEBUG=false.')}</Notice>}
                {access.forced_mode && <Notice tone="warn">{tr('TRACKFLOW_DASHBOARD_MODE in .env sets the mode to “{0}”. The choice below applies once you remove it.', access.forced_mode)}</Notice>}
                <form onSubmit={(e) => { e.preventDefault(); form.put('/settings/access', { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() }); }}>
                    <Card title={tr('Dashboard access')} description={loginRequired ? tr('Checked before the login. Your address is {0}.', access.your_ip) : tr('Login is not in use, so this decides who can see and change everything. Your address is {0}.', access.your_ip)}>
                        <fieldset><legend className="sr-only">{tr('Access mode')}</legend><div className="grid gap-2 sm:grid-cols-3">{Object.entries(MODES).map(([key, [label, help]]) => <label key={key} className={`rounded-lg border p-3 text-sm ${form.data.mode === key ? 'border-brand bg-brand-soft' : ''}`}><span className="flex items-center gap-2 font-medium"><input type="radio" name="mode" checked={form.data.mode === key} onChange={() => form.setData('mode', key as Access['mode'])} />{label}</span><span className="mt-1 block text-muted">{help}</span></label>)}</div>{errors.mode && <p className="field-error">{errors.mode}</p>}</fieldset>
                        {form.data.mode === 'allowlist' && <Field label={tr('Allowed addresses')} className="mt-4" error={listError} help={tr('One IP address or CIDR range per line.')}><textarea className="input font-mono" rows={4} value={list} placeholder={access.your_ip} onChange={(e) => { setList(e.target.value); form.setData('ip_allowlist', e.target.value.split(/\s+/).filter(Boolean)); }} /></Field>}
                        {form.data.mode === 'public' && !form.data.access_key_enabled && <div className="mt-4"><Notice tone="bad">{loginRequired ? tr('The login page is open to the whole internet. Turn on two-factor login for every owner and admin.') : tr('Anyone on the internet could read events, change integrations and delete websites. Create an owner account, or require an access key.')}</Notice></div>}
                        <div className="mt-4 divide-y border-t">
                            <div><Toggle label={tr('Require an access key')} help={access.access_key_last_four ? tr('Current key ends in {0}.', access.access_key_last_four) : tr('Create a key first.')} disabled={!access.access_key_last_four} checked={form.data.access_key_enabled} onChange={(v) => form.setData('access_key_enabled', v)} />{errors.access_key_enabled && <p className="field-error">{errors.access_key_enabled}</p>}{can.own && <div className="pb-3"><Button manage small icon="key" onClick={() => (access.access_key_last_four ? setConfirm(true) : router.post('/settings/access-key', {}, { preserveScroll: true, preserveState: true }))}>{access.access_key_last_four ? tr('Replace key') : tr('Create key')}</Button></div>}</div>
                            <Toggle label={tr('API accepts website secret keys')} checked={form.data.accept_website_secret} onChange={(v) => form.setData('accept_website_secret', v)} />
                            <Toggle label={tr('API accepts API keys')} help={tr('Keys with limited permissions, created per website.')} checked={form.data.accept_api_keys} onChange={(v) => form.setData('accept_api_keys', v)} />
                        </div>
                        <div className="mt-4 flex justify-end">{can.own ? <Button type="submit" variant="primary" busy={form.processing} disabled={!form.isDirty}>{tr('Save access settings')}</Button> : <p className="text-sm text-muted">{tr('Only an owner can change these settings.')}</p>}</div>
                    </Card>
                </form>
                <Alerts alerts={alerts} />
                <Card title={tr('Backups')} actions={backup.enabled ? <Badge tone="good" icon="check">{tr('On')}</Badge> : <Badge tone="warn" icon="alert">{tr('Off')}</Badge>}><BackupStatus backup={backup} /></Card>
                <Card title={tr('System')} description={tr('Set in .env. See docs/INSTALLATION.md.')}><dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">{Object.entries(system).map(([k, v]) => <div key={k} className="contents"><dt className="text-muted">{k}</dt><dd>{v}</dd></div>)}</dl></Card>
            </div>
            <Card title={tr('Audit log')} description={tr('Changes made through the dashboard and console.')} className="mt-5" flush>
                {audit.data.length ? <div className="overflow-x-auto"><table className="table"><thead><tr><th>{tr('Action')}</th><th>{tr('Subject')}</th><th>{tr('Details')}</th><th>{tr('Who')}</th><th>{tr('When')}</th></tr></thead><tbody>{audit.data.map((a) => <tr key={a.id}><td className="font-mono text-xs leading-5">{a.action}</td><td>{a.subject || '—'}{a.website && <span className="block text-xs text-muted">{a.website}</span>}</td><td className="max-w-xs font-mono text-xs break-words text-muted">{a.changes ? JSON.stringify(a.changes) : ''}</td><td className="text-muted">{a.user && <span className="block text-ink">{a.user}</span>}{a.ip ?? 'console'}</td><td className="whitespace-nowrap text-muted">{dateTime(a.at)}</td></tr>)}</tbody></table></div> : <EmptyState icon="list" title={tr('No changes recorded yet')} />}
                <Pagination page={audit} />
            </Card>
            <Confirm open={confirm} onClose={() => setConfirm(false)} busy={busy} action={tr('Replace key')} title={tr('Replace the access key?')} onConfirm={() => router.post('/settings/access-key', {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirm(false); } })}>{tr('Everyone else is signed out and needs the new key.')}</Confirm>
        </>
    );
}

function Alerts({ alerts }: { alerts: AlertSettings }) {
    const { can } = usePage().props.app;
    const [testing, setTesting] = useState(false);
    const form = useForm({ enabled: alerts.enabled, emails: alerts.emails, webhook_url: '', remove_webhook: false, cooldown_hours: alerts.cooldown_hours, failure_rate: alerts.failure_rate, quiet_hours: alerts.quiet_hours });
    const errors = form.errors as Record<string, string | undefined>;
    const amount = (key: 'cooldown_hours' | 'failure_rate' | 'quiet_hours', label: string, help: string, min: number, max: number) => (
        <Field label={label} help={help} error={errors[key]}><input className="input" type="number" min={min} max={max} required value={form.data[key]} onChange={(e) => form.setData(key, Number(e.target.value))} /></Field>
    );
    return (
        <Card title={tr('Alerts')} description={tr('Tells you when the worker or scheduler stops, deliveries fail, a token is refused, a website goes quiet, a job crashes or a backup is missing. Messages contain no visitor data.')}>
            {alerts.open.length > 0 && <div className="mb-4 space-y-2">{alerts.open.map((a) => <Notice key={a.message} tone="warn">{a.message} <span className="text-muted">{tr('Since {0}', dateTime(a.since))}</span></Notice>)}</div>}
            <form onSubmit={(e) => { e.preventDefault(); form.put('/settings/alerts', { preserveScroll: true, preserveState: true, onSuccess: () => { form.setData((d) => ({ ...d, webhook_url: '', remove_webhook: false })); } }); }}>
                <fieldset disabled={!can.own} className="min-w-0 space-y-4">
                    <Toggle label={tr('Send alerts')} checked={form.data.enabled} onChange={(v) => form.setData('enabled', v)} />
                    <Field label={tr('Email addresses')} optional help={tr('One per line.')} error={Object.entries(errors).find(([k]) => k.startsWith('emails'))?.[1]}><Lines rows={2} value={form.data.emails} onChange={(v) => form.setData('emails', v)} /></Field>
                    {!alerts.mail_ready && form.data.emails.length > 0 && <Notice tone="warn">{tr('Email is not set up: MAIL_MAILER in .env writes messages to a log file instead of sending them.')}</Notice>}
                    <Field label={tr('Webhook URL')} optional help={alerts.webhook_host ? tr('One is saved for {0}. Leave blank to keep it.', alerts.webhook_host) : tr('Receives JSON with a "text" field, as Slack expects.')} error={errors.webhook_url}><input className="input" type="url" autoComplete="off" value={form.data.webhook_url} onChange={(e) => form.setData('webhook_url', e.target.value)} /></Field>
                    {alerts.webhook_host && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.remove_webhook} onChange={(e) => form.setData('remove_webhook', e.target.checked)} />{tr('Remove the saved webhook')}</label>}
                    <div className="grid gap-4 sm:grid-cols-3">
                        {amount('cooldown_hours', tr('Remind every, hours'), tr('While a problem lasts.'), 1, 168)}
                        {amount('failure_rate', tr('Failure rate, %'), tr('Per account, in the last hour.'), 1, 100)}
                        {amount('quiet_hours', tr('Quiet website, hours'), tr('0 turns this check off.'), 0, 48)}
                    </div>
                </fieldset>
                {can.own && <div className="mt-4 flex justify-end gap-2"><Button busy={testing} onClick={() => router.post('/settings/alerts/test', {}, { preserveScroll: true, preserveState: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) })}>{tr('Send a test')}</Button><Button type="submit" variant="primary" busy={form.processing} disabled={!form.isDirty}>{tr('Save alerts')}</Button></div>}
            </form>
        </Card>
    );
}

function BackupStatus({ backup }: { backup: Backup }) {
    if (!backup.enabled) return <div className="space-y-3 text-sm"><p>{tr('The database is not being backed up by TrackFlow. Create a key, put it in .env and keep a copy elsewhere. Backups then run every night.')}</p><Code>php artisan trackflow:backup --new-key</Code></div>;
    return (
        <div className="space-y-3 text-sm">
            {backup.error && <Notice tone="bad">{tr('The last backup failed: {0}', backup.error)}</Notice>}
            <p>{backup.succeeded_at ? <>{tx('Last backup {0}: {1}, {2} KB. It was read back and is complete.', ago(backup.succeeded_at), <code className="break-all">{backup.file}</code>, Math.max(1, Math.round((backup.bytes ?? 0) / 1024)).toLocaleString('en-US'))}</> : tr('No backup has been made yet.')}</p>
            <p className="text-muted">{tr('Encrypted, kept for {0} days on this server. Copy them to another machine too.', backup.days)}</p>
        </div>
    );
}
