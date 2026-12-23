import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PlatformSelect } from '@/components/filters';
import { Badge, Button, Confirm, Dialog, EmptyState, Field, Notice, PageHeader, PlatformTag, Switch, Toggle } from '@/components/ui';
import { ago } from '@/lib';
import type { Option, Platform } from '@/types';
import { tr } from '@/i18n';

type Pixel = { id: number; name: string; external_id: string; platform: string; integration: string; integration_id: number; integration_active: boolean; credentials: { key: string; masked: string }[]; mode: 'production' | 'test'; has_test_code: boolean; is_active: boolean; last_event_at: string | null; websites: Option[]; settings: Settings };
type Settings = { send_ip?: boolean; send_user_agent?: boolean; method?: string; timeout?: number | null; template?: string | null };
type Account = Option & { platform: string };

export default function Pixels({ pixels, integrations, platforms }: { pixels: Pixel[]; integrations: Account[]; platforms: Platform[] }) {
    const [editing, setEditing] = useState<Pixel | 'new' | null>(null);
    const [removing, setRemoving] = useState<Pixel | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [platform, setPlatform] = useState('');
    const [search, setSearch] = useState('');
    const rows = pixels.filter((p) => (!platform || p.platform === platform) && `${p.name} ${p.external_id}`.toLowerCase().includes(search.toLowerCase()));
    const post = (p: Pixel, action: string) => router.post(`/pixels/${p.id}/${action}`, {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(`${p.id}${action}`), onFinish: () => setBusy(null) });
    const add = integrations.length ? <Button manage variant="primary" icon="plus" onClick={() => setEditing('new')}>{tr('Add pixel')}</Button> : <Link href="/integrations" className="btn btn-primary">{tr('Connect a platform first')}</Link>;
    return (
        <>
            <Head title={tr('Pixels & credentials')} />
            <PageHeader title={tr('Pixels & credentials')} description={tr('Pixels, datasets, conversion actions and endpoints, and the websites that feed them.')} actions={add} />
            {pixels.length > 0 && <div className="mb-4 flex flex-wrap gap-2"><input type="search" aria-label={tr('Name or ID')} placeholder={tr('Name or ID')} className="input w-full sm:w-64" value={search} onChange={(e) => setSearch(e.target.value)} /><PlatformSelect value={platform} onChange={setPlatform} /></div>}
            <div className="card overflow-x-auto">
                {rows.length ? (
                    <table className="table">
                        <thead><tr><th>{tr('Pixel')}</th><th>{tr('Account')}</th><th>{tr('Websites')}</th><th>{tr('Mode')}</th><th>{tr('Last event')}</th><th>{tr('On')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                        <tbody>{rows.map((p) => (
                            <tr key={p.id}>
                                <td className="max-w-72"><span className="font-medium">{p.name}</span><span className="block truncate font-mono text-xs text-muted" title={p.external_id}>{p.external_id}</span></td>
                                <td><PlatformTag platform={p.platform} /><span className="block text-xs text-muted">{p.integration}{!p.integration_active && tr(' (disabled)')}</span>{p.credentials.map((c) => <span key={c.key} className="block font-mono text-xs text-muted" title={c.key}>{c.masked}</span>)}</td>
                                <td>{p.websites.length ? p.websites.map((w) => w.name).join(', ') : <Badge tone="warn" icon="alert">{tr('None assigned')}</Badge>}</td>
                                <td>{p.mode === 'test' ? <Badge tone="warn">{tr('Test')}</Badge> : <Badge>{tr('Production')}</Badge>}</td>
                                <td className="whitespace-nowrap text-muted">{ago(p.last_event_at)}</td>
                                <td><Switch label={tr('{0} enabled', p.name)} checked={p.is_active} disabled={busy === `${p.id}toggle`} onChange={() => post(p, 'toggle')} /></td>
                                <td><span className="flex justify-end gap-1.5"><Button manage small busy={busy === `${p.id}test`} onClick={() => post(p, 'test')}>{tr('Test')}</Button><Button manage small onClick={() => setEditing(p)}>{tr('Edit')}</Button><Button manage small variant="ghost" className="text-bad" onClick={() => setRemoving(p)}>{tr('Delete')}</Button></span></td>
                            </tr>
                        ))}</tbody>
                    </table>
                ) : <EmptyState icon="key" title={pixels.length ? tr('No pixel matches') : tr('No pixels yet')} action={pixels.length ? undefined : add}>{pixels.length ? tr('Clear the search or platform filter.') : tr('A pixel links an account to the websites that send it events.')}</EmptyState>}
            </div>
            <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? tr('Add pixel') : tr('Edit {0}', editing?.name ?? '')}>{editing && <Editor key={editing === 'new' ? 'new' : editing.id} pixel={editing === 'new' ? null : editing} integrations={integrations} platforms={platforms} onDone={() => setEditing(null)} />}</Dialog>
            <Confirm open={removing !== null} onClose={() => setRemoving(null)} title={tr('Delete {0}?', removing?.name)} busy={busy === 'delete'} onConfirm={() => router.delete(`/pixels/${removing!.id}`, { preserveScroll: true, onStart: () => setBusy('delete'), onFinish: () => { setBusy(null); setRemoving(null); } })}>{tr('TrackFlow stops sending to it, and its own event mappings are deleted. Delivery history is kept.')}</Confirm>
        </>
    );
}

function Editor({ pixel, integrations, platforms, onDone }: { pixel: Pixel | null; integrations: Account[]; platforms: Platform[]; onDone: () => void }) {
    const { websites } = usePage().props.app;
    const form = useForm({
        integration_id: pixel?.integration_id ?? integrations[0].id, name: pixel?.name ?? '', external_id: pixel?.external_id ?? '', mode: pixel?.mode ?? 'production',
        test_event_code: '', website_ids: pixel?.websites.map((w) => w.id) ?? (websites.length === 1 ? [websites[0].id] : []),
        settings: { send_ip: true, send_user_agent: true, ...pixel?.settings } as Settings,
    });
    const account = integrations.find((i) => i.id === form.data.integration_id)!;
    const platform = platforms.find((p) => p.key === account.platform)!;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (x: Settings) => form.setData('settings', { ...form.data.settings, ...x });
    const webhook = platform.key === 'webhook';
    const usesCode = !['google_ads', 'webhook'].includes(platform.key);
    return (
        <form className="space-y-4" onSubmit={(e) => {
            e.preventDefault();
            const options = { preserveScroll: true, preserveState: true, onSuccess: onDone };
            form.transform((d) => {
                const { send_ip, send_user_agent, method, timeout, template } = d.settings;
                return { ...d, integration_id: pixel ? undefined : d.integration_id, settings: { send_ip, send_user_agent, ...(webhook ? { method: method ?? 'POST', timeout: timeout || null, template: template || null } : {}) } };
            });
            if (pixel) form.put(`/pixels/${pixel.id}`, options);
            else form.post('/pixels', options);
        }}>
            {!pixel && <Field label={tr('Account')} error={form.errors.integration_id}><select className="input" value={form.data.integration_id} onChange={(e) => form.setData('integration_id', Number(e.target.value))}>{integrations.map((i) => <option key={i.id} value={i.id}>{i.name}</option>)}</select></Field>}
            <Field label={tr('Name')} error={form.errors.name}><input className="input" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label={tr(platform.pixel_field.label)} help={platform.pixel_field.help && tr(platform.pixel_field.help)} error={form.errors.external_id}><input className="input font-mono" required autoComplete="off" placeholder={platform.pixel_field.placeholder} value={form.data.external_id} onChange={(e) => form.setData('external_id', e.target.value)} /></Field>
            <fieldset><legend className="label">{tr('Websites that send events here')}</legend>
                {websites.length ? <div className="max-h-44 space-y-1.5 overflow-y-auto rounded-lg border p-3 text-sm">{websites.map((w) => <label key={w.id} className="flex items-center gap-2"><input type="checkbox" checked={form.data.website_ids.includes(w.id)} onChange={(e) => form.setData('website_ids', e.target.checked ? [...form.data.website_ids, w.id] : form.data.website_ids.filter((id) => id !== w.id))} />{w.name}</label>)}</div> : <Notice>{tr('Add a website first, then assign it here.')}</Notice>}
            </fieldset>
            <Field label={tr('Mode')} error={form.errors.mode} help={form.data.mode === 'test' ? tr('Every event is sent as a test.') : tr('Events count as real conversions.')}><select className="input" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value as 'test')}><option value="production">{tr('Production')}</option><option value="test">{tr('Test')}</option></select></Field>
            {usesCode && <Field label={tr('Test event code')} optional={form.data.mode !== 'test'} help={pixel?.has_test_code ? tr('A code is saved. Leave blank to keep it. It is only sent with test events.') : platform.pixel_field.test} error={form.errors.test_event_code}><input className="input font-mono" autoComplete="off" value={form.data.test_event_code} onChange={(e) => form.setData('test_event_code', e.target.value)} /></Field>}
            {webhook && <div className="space-y-4 border-t pt-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={tr('Method')} error={errors['settings.method']}><select className="input" value={form.data.settings.method ?? 'POST'} onChange={(e) => set({ method: e.target.value })}>{['POST', 'PUT', 'PATCH'].map((m) => <option key={m}>{m}</option>)}</select></Field>
                    <Field label={tr('Timeout, seconds')} optional help={tr('1 to 30.')} error={errors['settings.timeout']}><input className="input" type="number" min={1} max={30} value={form.data.settings.timeout ?? ''} onChange={(e) => set({ timeout: e.target.value === '' ? null : Number(e.target.value) })} /></Field>
                </div>
                <Field label={tr('Payload template')} optional help={tr('JSON. Insert values with {{event.event_name}}, {{event.custom_data.value}} or {{event.user_data.em}}. Leave blank for the standard payload.')} error={errors['settings.template']}><textarea className="input font-mono" rows={5} spellCheck={false} placeholder={'{"name": "{{event.event_name}}", "amount": "{{event.custom_data.value}}"}'} value={form.data.settings.template ?? ''} onChange={(e) => set({ template: e.target.value })} /></Field>
            </div>}
            <div className="divide-y border-y"><Toggle label={tr("Send the visitor's IP address")} checked={form.data.settings.send_ip ?? true} onChange={(v) => set({ send_ip: v })} /><Toggle label={tr("Send the browser's user agent")} help={tr('Some platforms, such as Meta, refuse website events without it. Those events are then skipped, with the reason shown.')} checked={form.data.settings.send_user_agent ?? true} onChange={(v) => set({ send_user_agent: v })} /></div>
            <div className="flex justify-end gap-2 pt-2"><Button onClick={onDone}>{tr('Cancel')}</Button><Button type="submit" variant="primary" busy={form.processing}>{pixel ? tr('Save changes') : tr('Add pixel')}</Button></div>
        </form>
    );
}
