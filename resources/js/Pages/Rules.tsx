import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useFilters, WebsiteSelect } from '@/components/filters';
import { Icon } from '@/components/icons';
import { Badge, Button, Confirm, Dialog, EmptyState, Field, Notice, PageHeader, Pagination, Toggle } from '@/components/ui';
import type { Page } from '@/types';
import { tr } from '@/i18n';

type Parameter = { key: string; source: 'static' | 'attribute' | 'text' | 'query'; value: string };
type Rule = { id: number; website_id: number; website: string; name: string; trigger_type: 'page_view' | 'click' | 'form_submit' | 'visible'; selector: string | null; url_operator: string; url_value: string | null; event_name: string; parameters: Parameter[]; value: number | null; currency: string | null; once_per_page: boolean; is_enabled: boolean; priority: number; url_conditions: Condition[]; destinations: number[]; stop_others: boolean };
type Condition = { operator: string; value: string };
type Destination = { id: number; name: string; platform: string; website_ids: number[] };

const TRIGGERS = { page_view: tr('Page is opened'), click: tr('Element is clicked'), form_submit: tr('Form is submitted'), visible: tr('Element scrolls into view') };
const URLS: Record<string, string> = { any: tr('Any page'), equals: tr('URL is'), contains: tr('URL contains'), not_contains: tr('URL does not contain'), starts_with: tr('URL starts with'), ends_with: tr('URL ends with') };
const SOURCES = { static: tr('fixed value'), attribute: 'attribute', text: tr('text of'), query: tr('URL parameter') };
const HINTS = { static: 'gold', attribute: 'data-price or #product@data-price', text: '.product-title', query: 'plan' };

function describe(r: Pick<Rule, 'trigger_type' | 'selector' | 'url_operator' | 'url_value' | 'event_name'> & { url_conditions?: Condition[] }) {
    return tr('When {0}{1}{2}{3}, send {4}.', TRIGGERS[r.trigger_type].toLowerCase(), r.selector ? ` (${r.selector})` : '', r.url_operator === 'any' ? tr(' on any page') : tr(' where {0} “{1}”', URLS[r.url_operator], r.url_value ?? ''), (r.url_conditions ?? []).map((c) => tr(' and {0} “{1}”', URLS[c.operator], c.value)).join(''), r.event_name || '…');
}

export default function Rules({ filters, rules, eventNames, pixels }: { filters: { website_id: number | null }; rules: Page<Rule>; eventNames: string[]; pixels: Destination[] }) {
    const { websites } = usePage().props.app;
    const { apply, loading } = useFilters('/rules', filters);
    const [editing, setEditing] = useState<Rule | 'new' | null>(null);
    const [removing, setRemoving] = useState<Rule | null>(null);
    const add = <Button manage variant="primary" icon="plus" disabled={!websites.length} onClick={() => setEditing('new')}>{tr('Add rule')}</Button>;
    return (
        <>
            <Head title={tr('Tracking rules')} />
            <PageHeader title={tr('Tracking rules')} description={tr("Send events when visitors open a page, click, submit a form or see an element, without changing the website's code.")} actions={add} />
            <div className="mb-4"><WebsiteSelect value={filters.website_id} onChange={(v) => apply({ website_id: v ? Number(v) : null })} /></div>
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {rules.data.length ? <div className="overflow-x-auto"><table className="table"><thead><tr><th>{tr('Rule')}</th><th>{tr('Event')}</th><th>{tr('Website')}</th><th>{tr('State')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead><tbody>{rules.data.map((r) => (
                    <tr key={r.id}><td className="max-w-md"><span className="font-medium">{r.name}</span><span className="block text-muted break-words">{describe(r)}</span></td><td>{r.event_name}{r.value !== null && <span className="block text-xs text-muted">{r.value} {r.currency}</span>}</td><td>{r.website}</td><td>{r.is_enabled ? <Badge tone="good" icon="check">{tr('On')}</Badge> : <Badge icon="minus">{tr('Off')}</Badge>}</td><td><span className="flex justify-end gap-1.5"><a className="btn btn-secondary btn-sm" href={`/rules/${r.id}/preview`} target="_blank" rel="noreferrer">{tr('Preview on site')}</a><Button manage small onClick={() => setEditing(r)}>{tr('Edit')}</Button><Button manage small variant="ghost" className="text-bad" onClick={() => setRemoving(r)}>{tr('Delete')}</Button></span></td></tr>
                ))}</tbody></table></div> : <EmptyState icon="pointer" title={tr('No rules yet')} action={websites.length ? add : undefined}>{tr('For example, send Contact when someone clicks a phone link.')}</EmptyState>}
                <Pagination page={rules} />
            </div>
            <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? tr('Add rule') : tr('Edit rule')} wide>{editing && <Editor key={editing === 'new' ? 'new' : editing.id} rule={editing === 'new' ? null : editing} websiteId={filters.website_id} eventNames={eventNames} pixels={pixels} onDone={() => setEditing(null)} />}</Dialog>
            <Confirm open={removing !== null} onClose={() => setRemoving(null)} title={tr('Delete {0}?', removing?.name)} onConfirm={() => router.delete(`/rules/${removing!.id}`, { preserveScroll: true, onFinish: () => setRemoving(null) })}>{tr('The website stops sending this event within a minute.')}</Confirm>
        </>
    );
}

/** Checks the selector with the browser's own parser. */
function selectorError(selector: string | null) {
    if (!selector) return undefined;
    try { document.createDocumentFragment().querySelector(selector); return undefined; } catch { return tr('This is not a valid CSS selector.'); }
}

function Editor({ rule, websiteId, eventNames, pixels, onDone }: { rule: Rule | null; websiteId: number | null; eventNames: string[]; pixels: Destination[]; onDone: () => void }) {
    const { websites } = usePage().props.app;
    const form = useForm({
        website_id: rule?.website_id ?? websiteId ?? websites[0].id, name: rule?.name ?? '', trigger_type: rule?.trigger_type ?? ('click' as Rule['trigger_type']), selector: rule?.selector ?? '', url_operator: rule?.url_operator ?? 'any', url_value: rule?.url_value ?? '',
        event_name: rule?.event_name ?? 'Contact', value: rule?.value ?? ('' as number | ''), currency: rule?.currency ?? '', once_per_page: rule?.once_per_page ?? false, is_enabled: rule?.is_enabled ?? true, priority: rule?.priority ?? 100, parameters: rule?.parameters ?? ([] as Parameter[]),
        url_conditions: rule?.url_conditions ?? ([] as Condition[]), destinations: rule?.destinations ?? ([] as number[]), stop_others: rule?.stop_others ?? false,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const invalid = selectorError(d.selector);
    const available = pixels.filter((p) => p.website_ids.includes(d.website_id));
    const conditions = (next: Condition[]) => form.setData('url_conditions', next);
    const params = (next: Parameter[]) => form.setData('parameters', next);
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); if (invalid) return; const options = { preserveScroll: true, preserveState: true, onSuccess: onDone }; if (rule) form.put(`/rules/${rule.id}`, options); else form.post('/rules', options); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={tr('Rule name')} error={errors.name}><input className="input" required autoFocus placeholder={tr('Phone link clicked')} value={d.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field label={tr('Website')} error={errors.website_id}><select className="input" value={d.website_id} onChange={(e) => form.setData((old) => ({ ...old, website_id: Number(e.target.value), destinations: [] }))}>{websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
                <Field label={tr('When')} error={errors.trigger_type}><select className="input" value={d.trigger_type} onChange={(e) => form.setData('trigger_type', e.target.value as Rule['trigger_type'])}>{Object.entries(TRIGGERS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
                <Field label={tr('CSS selector')} optional={d.trigger_type === 'page_view' || d.trigger_type === 'form_submit'} error={invalid ?? errors.selector} help={d.trigger_type === 'page_view' ? tr('If set, the element must exist on the page.') : tr('For example a[href^="tel:"], #signup or .buy-button.')}><input className="input font-mono" required={d.trigger_type === 'click' || d.trigger_type === 'visible'} value={d.selector} onChange={(e) => form.setData('selector', e.target.value)} /></Field>
                <Field label={tr('On')} error={errors.url_operator}><select className="input" value={d.url_operator} onChange={(e) => form.setData('url_operator', e.target.value)}>{Object.entries(URLS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
                {d.url_operator !== 'any' && <Field label={tr('URL or path')} error={errors.url_value}><input className="input" required placeholder="/thank-you" value={d.url_value} onChange={(e) => form.setData('url_value', e.target.value)} /></Field>}
            </div>
            <fieldset><legend className="label">{tr('More URL conditions')}</legend><div className="space-y-2">
                {d.url_conditions.map((c, i) => { const set = (x: Partial<Condition>) => conditions(d.url_conditions.map((o, j) => (j === i ? { ...o, ...x } : o))); return <div key={i} className="flex flex-wrap gap-2"><select aria-label={tr('Condition')} className="input w-auto" value={c.operator} onChange={(e) => set({ operator: e.target.value })}>{Object.entries(URLS).filter(([k]) => k !== 'any').map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select><input aria-label={tr('URL or path')} className="input w-auto min-w-40 flex-1" required value={c.value} onChange={(e) => set({ value: e.target.value })} /><Button variant="ghost" aria-label={tr('Remove condition')} onClick={() => conditions(d.url_conditions.filter((_, j) => j !== i))}><Icon name="close" /></Button></div>; })}
                {d.url_conditions.length < 5 && <Button small icon="plus" onClick={() => conditions([...d.url_conditions, { operator: 'contains', value: '' }])}>{tr('Add condition')}</Button>}<p className="text-[0.8125rem] text-muted">{tr('All conditions must match.')}</p>
            </div></fieldset>
            <datalist id="rule-events">{eventNames.map((n) => <option key={n} value={n} />)}</datalist>
            <div className="grid gap-4 sm:grid-cols-3"><Field label={tr('Send event')} error={errors.event_name}><input className="input" required list="rule-events" value={d.event_name} onChange={(e) => form.setData('event_name', e.target.value)} /></Field><Field label={tr('Value')} optional={d.event_name !== 'Purchase'} error={errors.value}><input className="input" type="number" min={0} step="0.01" value={d.value} onChange={(e) => form.setData('value', e.target.value === '' ? '' : Number(e.target.value))} /></Field><Field label={tr('Currency')} optional error={errors.currency}><input className="input" maxLength={3} placeholder={tr('Website default')} value={d.currency} onChange={(e) => form.setData('currency', e.target.value.toUpperCase())} /></Field></div>
            <fieldset><legend className="label">{tr('Parameters')}</legend><div className="space-y-2">
                {d.parameters.map((p, i) => { const set = (x: Partial<Parameter>) => params(d.parameters.map((o, j) => (j === i ? { ...o, ...x } : o))); const error = Object.entries(errors).find(([k]) => k.startsWith(`parameters.${i}.`))?.[1]; return <div key={i}><div className="flex flex-wrap gap-2"><input aria-label={tr('Parameter name')} className="input w-auto min-w-32 flex-1 font-mono" placeholder="value" required value={p.key} onChange={(e) => set({ key: e.target.value })} /><select aria-label={tr('Source')} className="input w-auto" value={p.source} onChange={(e) => set({ source: e.target.value as 'text' })}>{Object.entries(SOURCES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select><input aria-label={tr('Source value')} className="input w-auto min-w-40 flex-1" placeholder={HINTS[p.source]} required value={p.value} onChange={(e) => set({ value: e.target.value })} /><Button variant="ghost" aria-label={tr('Remove parameter')} onClick={() => params(d.parameters.filter((_, j) => j !== i))}><Icon name="close" /></Button></div>{error && <p className="field-error">{error}</p>}</div>; })}
                <Button small icon="plus" onClick={() => params([...d.parameters, { key: '', source: 'static', value: '' }])}>{tr('Add parameter')}</Button><p className="text-[0.8125rem] text-muted">{tr('Form fields are never read, so visitors’ input stays private.')}</p>
            </div></fieldset>
            {available.length > 0 && <fieldset><legend className="label">{tr('Send to')}</legend><div className="flex flex-wrap gap-x-5 gap-y-2 text-sm"><label className="flex items-center gap-2"><input type="checkbox" checked={!d.destinations.length} onChange={() => form.setData('destinations', [])} />{tr('Every pixel of this website')}</label>{available.map((p) => <label key={p.id} className="flex items-center gap-2"><input type="checkbox" checked={d.destinations.includes(p.id)} onChange={(e) => form.setData('destinations', e.target.checked ? [...d.destinations, p.id] : d.destinations.filter((id) => id !== p.id))} />{p.name}</label>)}</div>{Object.entries(errors).find(([k]) => k.startsWith('destinations'))?.[1] && <p className="field-error">{Object.entries(errors).find(([k]) => k.startsWith('destinations'))![1]}</p>}</fieldset>}
            <Field label={tr('Priority')} help={tr('1 to 1000. Rules with a lower number run first.')} error={errors.priority} className="max-w-xs"><input className="input" type="number" min={1} max={1000} required value={d.priority} onChange={(e) => form.setData('priority', Number(e.target.value))} /></Field>
            <div className="divide-y border-y"><Toggle label={tr('Stop later rules')} help={tr('When this rule matches, rules with a higher number do not run for the same action.')} checked={d.stop_others} onChange={(v) => form.setData('stop_others', v)} /><Toggle label={tr('At most once per page')} checked={d.once_per_page} onChange={(v) => form.setData('once_per_page', v)} /><Toggle label={tr('Rule is on')} checked={d.is_enabled} onChange={(v) => form.setData('is_enabled', v)} /></div>
            <Notice>{describe({ ...d, selector: d.selector || null })}</Notice>
            <div className="flex justify-end gap-2"><Button onClick={onDone}>{tr('Cancel')}</Button><Button type="submit" variant="primary" busy={form.processing}>{rule ? tr('Save changes') : tr('Add rule')}</Button></div>
        </form>
    );
}
