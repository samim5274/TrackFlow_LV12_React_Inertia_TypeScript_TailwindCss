import { Head, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useState } from 'react';
import { PlatformSelect, useFilters, WebsiteSelect } from '@/components/filters';
import { Icon } from '@/components/icons';
import { Badge, Button, Card, Confirm, Dialog, EmptyState, ErrorState, Field, JsonView, Notice, PageHeader, Pagination, PlatformTag, Toggle } from '@/components/ui';
import { errorMessage } from '@/lib';
import type { Json, Page, Platform } from '@/types';
import { tr, tx } from '@/i18n';

type Condition = { field: string; operator: string; value: string };
type Parameter = { target_key: string; source_type: 'field' | 'static'; source_value: string };
type Mapping = { id: number; website_id: number; website: string; platform: string; tracking_pixel_id: number | null; pixel: string | null; source_event: string; target_event: string; conditions: Condition[]; parameters: Parameter[]; is_enabled: boolean; priority: number };
type PixelOption = { id: number; name: string; platform: string; website_ids: number[] };
type Props = { filters: { website_id: number | null; platform: string | null }; platforms: Platform[]; eventNames: string[]; defaults: Record<string, Record<string, string | null>>; pixels: PixelOption[]; mappings: Page<Mapping> };

const OPERATORS: Record<string, string> = { equals: 'is', not_equals: tr('is not'), contains: 'contains', not_contains: tr('does not contain'), starts_with: tr('starts with'), greater_than: tr('is greater than'), less_than: tr('is less than'), exists: tr('is present') };
const FIELDS = ['custom_data.value', 'custom_data.currency', 'custom_data.order_id', 'custom_data.content_ids', 'custom_data.content_name', 'custom_data.search_string', 'event_source_url', 'source', 'event_id', 'context.utm.source', 'context.utm.campaign'];

export default function Mappings({ filters, platforms, eventNames, defaults, pixels, mappings }: Props) {
    const { websites } = usePage().props.app;
    const { apply, loading } = useFilters('/mappings', filters);
    const [editing, setEditing] = useState<Mapping | 'new' | null>(null);
    const [removing, setRemoving] = useState<Mapping | null>(null);
    const add = <Button manage variant="primary" icon="plus" disabled={!websites.length} onClick={() => setEditing('new')}>{tr('Add mapping')}</Button>;
    return (
        <>
            <Head title={tr('Event mapping')} />
            <PageHeader title={tr('Event mapping')} description={tr('Rename events for a platform, add parameters, send them only under conditions, or switch them off.')} actions={add} />
            <div className="mb-4 flex flex-wrap gap-2"><WebsiteSelect value={filters.website_id} onChange={(v) => apply({ website_id: v ? Number(v) : null })} /><PlatformSelect value={filters.platform} onChange={(v) => apply({ platform: v || null })} /></div>
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {mappings.data.length ? <div className="overflow-x-auto"><table className="table">
                    <thead><tr><th>{tr('Event')}</th><th>{tr('Sent as')}</th><th>{tr('Website')}</th><th>{tr('Platform')}</th><th>{tr('Conditions')}</th><th>{tr('State')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                    <tbody>{mappings.data.map((m) => (
                        <tr key={m.id}>
                            <td className="font-medium">{m.source_event}</td>
                            <td>{m.is_enabled ? m.target_event : <span className="text-muted">{tr('Not sent')}</span>}{m.parameters.length > 0 && <span className="block text-xs text-muted">{tx('{0} parameter{1}', m.parameters.length, m.parameters.length > 1 && 's')}</span>}</td>
                            <td>{m.website}</td><td><PlatformTag platform={m.platform} />{m.pixel && <span className="block text-xs text-muted">{tr('{0} only', m.pixel)}</span>}</td>
                            <td className="text-sm">{m.conditions.length ? m.conditions.map((c, i) => <span key={i} className="block"><code className="text-xs">{c.field}</code> {OPERATORS[c.operator]} {c.value}</span>) : <span className="text-muted">{tr('Always')}</span>}</td>
                            <td>{m.is_enabled ? <Badge tone="good" icon="check">{tr('On')}</Badge> : <Badge icon="minus">{tr('Blocks event')}</Badge>}</td>
                            <td><span className="flex justify-end gap-1.5"><Button manage small onClick={() => setEditing(m)}>{tr('Edit')}</Button><Button manage small variant="ghost" className="text-bad" onClick={() => setRemoving(m)}>{tr('Delete')}</Button></span></td>
                        </tr>
                    ))}</tbody>
                </table></div> : <EmptyState icon="shuffle" title={tr('No custom mappings')} action={websites.length ? add : undefined}>{tr('The defaults below apply. Google Ads always needs a mapping, because each conversion action stands for one goal.')}</EmptyState>}
                <Pagination page={mappings} />
            </div>
            <Card title={tr('Defaults')} description={tr('What each platform receives when no mapping exists. Other event names go to Meta, TikTok and webhooks unchanged; Snapchat needs a mapping.')} className="mt-5" flush>
                <div className="overflow-x-auto"><table className="table"><thead><tr><th>{tr('Event')}</th>{platforms.map((p) => <th key={p.key}><PlatformTag platform={p.key} /></th>)}</tr></thead><tbody>{eventNames.map((n) => <tr key={n}><td className="font-medium">{n}</td>{platforms.map((p) => <td key={p.key}>{defaults[p.key][n] ?? <span className="text-muted">{tr('Needs mapping')}</span>}</td>)}</tr>)}</tbody></table></div>
            </Card>
            <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? tr('Add mapping') : tr('Edit mapping')} wide>{editing && <Editor key={editing === 'new' ? 'new' : editing.id} mapping={editing === 'new' ? null : editing} platforms={platforms} eventNames={eventNames} pixels={pixels} initial={filters} onDone={() => setEditing(null)} />}</Dialog>
            <Confirm open={removing !== null} onClose={() => setRemoving(null)} title={tr('Delete this mapping?')} onConfirm={() => router.delete(`/mappings/${removing!.id}`, { preserveScroll: true, onFinish: () => setRemoving(null) })}>{tr('{0} goes back to the default for this platform.', removing?.source_event)}</Confirm>
        </>
    );
}

function Editor({ mapping, platforms, eventNames, pixels, initial, onDone }: { mapping: Mapping | null; platforms: Platform[]; eventNames: string[]; pixels: PixelOption[]; initial: Props['filters']; onDone: () => void }) {
    const { websites } = usePage().props.app;
    const form = useForm({
        website_id: mapping?.website_id ?? initial.website_id ?? websites[0].id, platform: mapping?.platform ?? initial.platform ?? 'meta', tracking_pixel_id: mapping?.tracking_pixel_id ?? null,
        source_event: mapping?.source_event ?? 'Purchase', target_event: mapping?.target_event ?? (initial.platform === 'google_ads' ? 'conversion' : 'Purchase'), is_enabled: mapping?.is_enabled ?? true, priority: mapping?.priority ?? 100,
        conditions: mapping?.conditions ?? ([] as Condition[]), parameters: mapping?.parameters ?? ([] as Parameter[]),
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const [sample, setSample] = useState('{\n  "value": 1200,\n  "order_id": "ORDER-1001"\n}');
    const [preview, setPreview] = useState<{ sent: boolean; reason?: string; event_name?: string; custom_data?: Json } | null>(null);
    const [previewError, setPreviewError] = useState<string | null>(null);
    const available = pixels.filter((p) => p.platform === d.platform && p.website_ids.includes(d.website_id));
    const target = platforms.find((p) => p.key === d.platform)!;
    const conditions = (next: Condition[]) => form.setData('conditions', next);
    const parameters = (next: Parameter[]) => form.setData('parameters', next);
    const rowError = (group: string, i: number) => Object.entries(errors).find(([k]) => k.startsWith(`${group}.${i}.`))?.[1];
    const run = async () => {
        setPreview(null);
        setPreviewError(null);
        try {
            setPreview((await axios.post('/mappings/preview', { ...d, sample: { custom_data: JSON.parse(sample) } })).data);
        } catch (e) {
            setPreviewError(e instanceof SyntaxError ? tr('The sample is not valid JSON.') : errorMessage(e));
        }
    };
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); const options = { preserveScroll: true, preserveState: true, onSuccess: onDone }; if (mapping) form.put(`/mappings/${mapping.id}`, options); else form.post('/mappings', options); }}>
            <datalist id="event-names">{eventNames.map((n) => <option key={n} value={n} />)}</datalist><datalist id="target-events">{target.target_events.map((n) => <option key={n} value={n} />)}</datalist><datalist id="fields">{FIELDS.map((f) => <option key={f} value={f} />)}</datalist>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={tr('Website')} error={errors.website_id}><select className="input" value={d.website_id} onChange={(e) => form.setData({ ...d, website_id: Number(e.target.value), tracking_pixel_id: null })}>{websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
                <Field label={tr('Platform')} error={errors.platform}><select className="input" value={d.platform} onChange={(e) => form.setData({ ...d, platform: e.target.value, tracking_pixel_id: null, target_event: e.target.value === 'google_ads' ? 'conversion' : d.target_event })}>{platforms.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select></Field>
                <Field label={tr('Applies to')} error={errors.tracking_pixel_id} className="sm:col-span-2" help={d.platform === 'google_ads' ? tr('Choose the conversion action this event should count towards.') : tr('A mapping for one pixel replaces the platform-wide ones.')}><select className="input" value={d.tracking_pixel_id ?? ''} onChange={(e) => form.setData('tracking_pixel_id', e.target.value ? Number(e.target.value) : null)}><option value="">{tr('Every {0} pixel of this website', target.label)}</option>{available.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                <Field label={tr('When the website sends')} error={errors.source_event}><input className="input" required list="event-names" value={d.source_event} onChange={(e) => form.setData('source_event', e.target.value)} /></Field>
                <Field label={tr('Send it as')} error={errors.target_event} help={d.platform === 'google_ads' ? 'Google uses the conversion action, so this is only a label.' : undefined}><input className="input" required list="target-events" value={d.target_event} onChange={(e) => form.setData('target_event', e.target.value)} /></Field>
            </div>
            <fieldset><legend className="label">{tx('Conditions {0}', <span className="font-normal text-muted">{tr('(all must be true)')}</span>)}</legend><div className="space-y-2">
                {d.conditions.map((c, i) => { const set = (x: Partial<Condition>) => conditions(d.conditions.map((o, j) => (j === i ? { ...o, ...x } : o))); return <div key={i}><div className="flex flex-wrap gap-2"><input aria-label={tr('Field')} className="input w-auto min-w-40 flex-1 font-mono" list="fields" required value={c.field} onChange={(e) => set({ field: e.target.value })} /><select aria-label={tr('Operator')} className="input w-auto" value={c.operator} onChange={(e) => set({ operator: e.target.value })}>{Object.entries(OPERATORS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>{c.operator !== 'exists' && <input aria-label={tr('Value')} className="input w-auto min-w-32 flex-1" value={c.value ?? ''} onChange={(e) => set({ value: e.target.value })} />}<Button variant="ghost" aria-label={tr('Remove condition')} onClick={() => conditions(d.conditions.filter((_, j) => j !== i))}><Icon name="close" /></Button></div>{rowError('conditions', i) && <p className="field-error">{rowError('conditions', i)}</p>}</div>; })}
                <Button small icon="plus" onClick={() => conditions([...d.conditions, { field: 'custom_data.value', operator: 'greater_than', value: '0' }])}>{tr('Add condition')}</Button>
            </div></fieldset>
            <fieldset><legend className="label">{tx('Parameters {0}', <span className="font-normal text-muted">{tr('(added to, or replacing, the event’s own)')}</span>)}</legend><div className="space-y-2">
                {d.parameters.map((p, i) => { const set = (x: Partial<Parameter>) => parameters(d.parameters.map((o, j) => (j === i ? { ...o, ...x } : o))); return <div key={i}><div className="flex flex-wrap gap-2"><input aria-label={tr('Parameter name')} className="input w-auto min-w-32 flex-1 font-mono" placeholder="value" required value={p.target_key} onChange={(e) => set({ target_key: e.target.value })} /><select aria-label={tr('Source')} className="input w-auto" value={p.source_type} onChange={(e) => set({ source_type: e.target.value as 'field' })}><option value="field">{tr('from field')}</option><option value="static">{tr('fixed value')}</option></select><input aria-label={p.source_type === 'field' ? tr('Source field') : tr('Fixed value')} className="input w-auto min-w-40 flex-1" list={p.source_type === 'field' ? 'fields' : undefined} required value={p.source_value} onChange={(e) => set({ source_value: e.target.value })} /><Button variant="ghost" aria-label={tr('Remove parameter')} onClick={() => parameters(d.parameters.filter((_, j) => j !== i))}><Icon name="close" /></Button></div>{rowError('parameters', i) && <p className="field-error">{rowError('parameters', i)}</p>}</div>; })}
                <Button small icon="plus" onClick={() => parameters([...d.parameters, { target_key: '', source_type: 'field', source_value: 'custom_data.' }])}>{tr('Add parameter')}</Button>
            </div></fieldset>
            <div className="grid items-start gap-4 sm:grid-cols-2"><Field label={tr('Priority')} help={tr('Lower runs first. The first mapping whose conditions match is used.')} error={errors.priority}><input type="number" min={1} max={1000} className="input" value={d.priority} onChange={(e) => form.setData('priority', Number(e.target.value))} /></Field><Toggle label={tr('Send to this platform')} help={tr('Off keeps the event away from it.')} checked={d.is_enabled} onChange={(v) => form.setData('is_enabled', v)} /></div>
            <details><summary className="text-sm font-medium">{tr('Try it on a sample')}</summary><div className="mt-3 space-y-3"><Field label={tr('Sample event data (JSON)')}><textarea rows={5} className="input font-mono" value={sample} onChange={(e) => setSample(e.target.value)} /></Field><Button small onClick={run}>{tr('Preview')}</Button>{previewError && <ErrorState message={previewError} />}{preview && (preview.sent ? <><Notice tone="good">{tr('Sent as {0}.', preview.event_name)}</Notice><JsonView value={preview.custom_data} /></> : <Notice tone="warn">{tr('Not sent. {0}', preview.reason)}</Notice>)}</div></details>
            <div className="flex justify-end gap-2"><Button onClick={onDone}>{tr('Cancel')}</Button><Button type="submit" variant="primary" busy={form.processing}>{mapping ? tr('Save changes') : tr('Add mapping')}</Button></div>
        </form>
    );
}
