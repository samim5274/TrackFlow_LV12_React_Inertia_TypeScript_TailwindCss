import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Badge, Button, Confirm, Dialog, EmptyState, Field, Notice, PageHeader, PlatformTag } from '@/components/ui';
import { ago, dateTime, platformName } from '@/lib';
import type { FieldSpec, Platform } from '@/types';

type Integration = {
    id: number; name: string; platform: string; api_version: string | null; settings: Record<string, string>; is_active: boolean;
    credentials: Record<string, { masked: string; rotated_at: string | null }>; pixels_count: number; websites: string[];
    last_connection_status: 'ok' | 'warning' | 'failed' | null; last_connection_message: string | null; last_connection_at: string | null;
    last_success_at: string | null; last_error_at: string | null; errors: { id: number; code: string | null; message: string | null; http_status: number | null; at: string | null }[];
};
type Values = Record<string, string>;
const CONNECTION = { ok: ['good', 'check', 'Connected'], warning: ['warn', 'alert', 'Not confirmed'], failed: ['bad', 'close', 'Connection failed'] } as const;

export default function Integrations({ integrations, platforms }: { integrations: Integration[]; platforms: Platform[] }) {
    const [editing, setEditing] = useState<Integration | 'new' | null>(null);
    const [removing, setRemoving] = useState<Integration | null>(null);
    const [errors, setErrors] = useState<Integration | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const post = (i: Integration, action: string) => router.post(`/integrations/${i.id}/${action}`, {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(`${i.id}${action}`), onFinish: () => setBusy(null) });
    const add = <Button manage variant="primary" icon="plus" onClick={() => setEditing('new')}>Add integration</Button>;
    return (
        <>
            <Head title="Integrations" />
            <PageHeader title="Integrations" description="Accounts on ad platforms. Add several per platform if you need to; tokens are encrypted and never shown again." actions={add} />
            {integrations.length ? (
                <ul className="grid gap-4 lg:grid-cols-2">
                    {integrations.map((i) => {
                        const c = i.last_connection_status ? CONNECTION[i.last_connection_status] : null;
                        return (
                            <li key={i.id} className="card flex flex-col p-5">
                                <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><h2 className="truncate font-semibold">{i.name}</h2><p className="mt-0.5 text-sm text-muted"><PlatformTag platform={i.platform} /></p></div>
                                    <span className="flex gap-1.5">{!i.is_active && <Badge icon="minus">Disabled</Badge>}{c ? <Badge tone={c[0]} icon={c[1]}>{c[2]}</Badge> : <Badge>Not tested</Badge>}</span></div>
                                <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                                    {Object.entries(i.credentials).map(([key, value]) => <div key={key} className="contents"><dt className="text-muted">{platforms.find((p) => p.key === i.platform)?.credential_fields.find((f) => f.key === key)?.label ?? key}</dt><dd className="font-mono text-xs leading-5" title={`Saved ${dateTime(value.rotated_at)}`}>{value.masked}</dd></div>)}
                                    <dt className="text-muted">Websites</dt><dd>{i.websites.join(', ') || 'None yet'}</dd>
                                    <dt className="text-muted">Last success</dt><dd>{ago(i.last_success_at)}</dd>
                                    {i.last_error_at && <><dt className="text-muted">Last error</dt><dd>{ago(i.last_error_at)}{i.errors.length > 0 && <button className="ml-2 text-brand hover:underline" onClick={() => setErrors(i)}>Error history</button>}</dd></>}
                                </dl>
                                {i.last_connection_message && i.last_connection_status !== 'ok' && <p className="mt-3 text-sm break-words text-muted">{i.last_connection_message}</p>}
                                {i.pixels_count === 0 && <div className="mt-3"><Notice>Nothing is sent yet. <Link href="/pixels" className="font-medium text-brand hover:underline">Add a pixel</Link> to this account.</Notice></div>}
                                <div className="mt-auto flex flex-wrap gap-2 pt-5"><Button manage small icon="refresh" busy={busy === `${i.id}test`} onClick={() => post(i, 'test')}>Test connection</Button><Button manage small onClick={() => setEditing(i)}>Edit</Button><Button manage small busy={busy === `${i.id}toggle`} onClick={() => post(i, 'toggle')}>{i.is_active ? 'Disable' : 'Enable'}</Button><Button manage small variant="ghost" className="ml-auto text-bad" onClick={() => setRemoving(i)}>Delete</Button></div>
                            </li>
                        );
                    })}
                </ul>
            ) : <div className="card"><EmptyState icon="plug" title="No platform connected" action={add}>Connect Meta, Google Ads, TikTok, Snapchat or your own endpoint.</EmptyState></div>}
            <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add integration' : `Edit ${editing?.name ?? ''}`} wide>{editing && <Editor key={editing === 'new' ? 'new' : editing.id} integration={editing === 'new' ? null : editing} platforms={platforms} onDone={() => setEditing(null)} />}</Dialog>
            <Dialog open={errors !== null} onClose={() => setErrors(null)} title={`Recent errors: ${errors?.name ?? ''}`} wide><ul className="divide-y text-sm">{errors?.errors.map((e) => <li key={e.id} className="py-3"><p className="break-words">{e.message}</p><p className="mt-1 text-xs text-muted">{[e.code, e.http_status && `HTTP ${e.http_status}`, dateTime(e.at)].filter(Boolean).join(' · ')}</p></li>)}</ul></Dialog>
            <Confirm open={removing !== null} onClose={() => setRemoving(null)} title={`Delete ${removing?.name}?`} busy={busy === 'delete'} onConfirm={() => router.delete(`/integrations/${removing!.id}`, { preserveScroll: true, onStart: () => setBusy('delete'), onFinish: () => { setBusy(null); setRemoving(null); } })}>Its credentials and {removing?.pixels_count} pixel(s) are deleted and nothing more is sent through it. Event history is kept.</Confirm>
        </>
    );
}

function Editor({ integration, platforms, onDone }: { integration: Integration | null; platforms: Platform[]; onDone: () => void }) {
    const form = useForm({ platform: integration?.platform ?? platforms[0].key, name: integration?.name ?? '', api_version: integration?.api_version ?? '', credentials: {} as Values, settings: { ...integration?.settings } as Values });
    const platform = platforms.find((p) => p.key === form.data.platform)!;
    const errors = form.errors as Record<string, string | undefined>;
    const input = (group: 'credentials' | 'settings', f: FieldSpec) => {
        const saved = group === 'credentials' ? integration?.credentials[f.key] : undefined;
        const props = { className: `input ${group === 'credentials' ? 'font-mono' : ''}`, autoComplete: 'off', spellCheck: false, required: f.required && !saved, placeholder: saved ? `${saved.masked} — leave blank to keep` : f.placeholder, value: form.data[group][f.key] ?? '', onChange: (e: { target: { value: string } }) => form.setData(group, { ...form.data[group], [f.key]: e.target.value }) };
        return <Field key={group + f.key} label={f.label} optional={!f.required} help={f.help} error={errors[`${group}.${f.key}`]}>{f.multiline ? <textarea rows={2} {...props} /> : <input {...props} />}</Field>;
    };
    return (
        <form className="space-y-4" onSubmit={(e) => {
            e.preventDefault();
            const options = { preserveScroll: true, preserveState: true, onSuccess: onDone };
            form.transform((d) => (integration ? { ...d, platform: undefined } : d));
            if (integration) form.put(`/integrations/${integration.id}`, options);
            else form.post('/integrations', options);
        }}>
            {!integration && <Field label="Platform" error={errors.platform}><select className="input" value={form.data.platform} onChange={(e) => form.setData({ ...form.data, platform: e.target.value, credentials: {}, settings: {}, api_version: '' })}>{platforms.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select></Field>}
            {platform.key === 'google_ads' && <Notice>Uses Google&rsquo;s Data Manager API. Since June 2026 new integrations can no longer upload conversions through the Google Ads API. No developer token is needed.</Notice>}
            <Field label="Account name" help="Only shown here." error={errors.name}><input className="input" required autoFocus value={form.data.name} placeholder={`${platformName(platform.key)} – main account`} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            {platform.credential_fields.map((f) => input('credentials', f))}
            {platform.setting_fields.map((f) => input('settings', f))}
            {platform.default_api_version && <Field label="API version" optional error={errors.api_version} help={`Leave blank to follow the system default, ${platform.default_api_version}.`}><input className="input" placeholder={platform.default_api_version} value={form.data.api_version} onChange={(e) => form.setData('api_version', e.target.value)} /></Field>}
            <div className="flex justify-end gap-2 pt-2"><Button onClick={onDone}>Cancel</Button><Button type="submit" variant="primary" busy={form.processing}>{integration ? 'Save changes' : 'Add integration'}</Button></div>
        </form>
    );
}
