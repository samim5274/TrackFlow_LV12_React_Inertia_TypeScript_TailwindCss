import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/components/charts';
import { DateRange, FilterSelect, useFilters, WebsiteSelect } from '@/components/filters';
import { Icon } from '@/components/icons';
import { Tile } from '@/components/report';
import { Button, Card, Code, Confirm, Dialog, EmptyState, Field, Notice, PageHeader, Pagination, PlatformTag } from '@/components/ui';
import { day, number, platformName, PLATFORMS } from '@/lib';
import { iso } from '@/today';
import type { Page } from '@/types';
import { tr } from '@/i18n';

type Spend = { id: number; date: string; website: string; platform: string; campaign: string; currency: string; amount: number };
type Rate = { id: number; date: string; currency: string; quote: string; rate: number };
type Filters = { from: string; to: string; website_id: number | null; currency: string };
type Report = {
    currency: string; revenue: number; spend: number; orders: number; roas: number | null; cost_per_order: number | null;
    days: { date: string; revenue: number; spend: number; orders: number }[];
    by_platform: { platform: string; spend: number }[];
    missing_rates: { currency: string; quote: string; date: string }[];
};
type Props = { filters: Filters; report: Report; timezone: string; spend: Page<Spend>; rates: Rate[]; currencies: string[] };

const money = (value: number, currency: string) => `${value.toLocaleString('en-US', { maximumFractionDigits: 2 })} ${currency}`;
const name = (platform: string) => (platform === 'other' ? tr('Other') : platformName(platform));

export default function AdSpend({ filters, report: r, timezone, spend, rates, currencies }: Props) {
    const { apply, loading } = useFilters('/ad-spend', filters);
    const { app } = usePage().props;
    const today = iso(timezone);
    const [dialog, setDialog] = useState<'spend' | 'import' | 'rate' | null>(null);
    const [removing, setRemoving] = useState<{ url: string; title: string } | null>(null);
    const [preset, setPreset] = useState<Partial<Rate>>({});
    const close = () => setDialog(null);
    const site = app.websites.find((w) => w.id === filters.website_id) ?? app.websites[0];
    const addRate = (rate: Partial<Rate> = {}) => { setPreset(rate); setDialog('rate'); };
    return (
        <>
            <Head title={tr('Ad spend')} />
            <PageHeader title={tr('Ad spend')} description={tr('Purchase value against what you spent on ads. You enter the spend; TrackFlow does not read it from the platforms.')}
                actions={site && <><Button manage onClick={() => setDialog('import')}>{tr('Import CSV')}</Button><Button manage variant="primary" icon="plus" onClick={() => setDialog('spend')}>{tr('Add spend')}</Button></>} />
            <div className="mb-5 flex flex-wrap items-center gap-2">
                <DateRange from={filters.from} to={filters.to} today={today} onChange={apply} />
                <WebsiteSelect value={filters.website_id} onChange={(v) => apply({ website_id: v ? Number(v) : null })} />
                <FilterSelect label={tr('Currency')} value={filters.currency} options={currencies.map((c) => ({ value: c, label: c }))} onChange={(v) => apply({ currency: v })} />
                {loading && <Icon name="refresh" className="size-4 animate-spin text-muted" />}
            </div>
            <div className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
                {r.missing_rates.map((m) => (
                    <Notice key={m.currency} tone="warn">
                        <p>{tr('Amounts in {0} are left out: there is no rate to {1} for {2}.', m.currency, m.quote, day(m.date))}</p>
                        <Button manage small className="mt-2" onClick={() => addRate({ currency: m.currency, quote: m.quote, date: m.date })}>{tr('Add rate')}</Button>
                    </Notice>
                ))}
                <section aria-label={tr('Key figures')} className="card grid grid-cols-2 gap-px overflow-hidden bg-line md:grid-cols-4">
                    <Tile label={tr('Purchase value')} value={money(r.revenue, r.currency)} hint={tr('The value of Purchase events, without test events')} />
                    <Tile label={tr('Ad spend')} value={money(r.spend, r.currency)} />
                    <Tile label={tr('ROAS')} value={r.roas === null ? '—' : `${r.roas}×`} hint={tr('Purchase value ÷ ad spend')} />
                    <Tile label={tr('Spend per purchase')} value={r.cost_per_order === null ? '—' : money(r.cost_per_order, r.currency)} hint={tr('Ad spend ÷ purchases ({0})', number(r.orders))} />
                </section>
                <div className="grid gap-5 lg:grid-cols-[2fr_1fr]">
                    <ChartCard title={tr('Value and spend')} description={tr('Per day in {0}, {1}', r.currency, timezone)} empty={!r.revenue && !r.spend}
                        table={{ head: [tr('Day'), tr('Purchases'), tr('Purchase value'), tr('Ad spend')], rows: r.days.map((d) => [day(d.date), d.orders, d.revenue, d.spend]) }}>
                        <LineChart label={tr('Purchase value and ad spend per day')} data={r.days} series={[{ key: 'revenue', label: tr('Purchase value'), color: 'var(--series-1)' }, { key: 'spend', label: tr('Ad spend'), color: 'var(--series-2)' }]} />
                    </ChartCard>
                    <ChartCard title={tr('Spend by platform')} empty={!r.by_platform.length} table={{ head: [tr('Platform'), tr('Ad spend')], rows: r.by_platform.map((p) => [name(p.platform), p.spend]) }}>
                        <BarList rows={r.by_platform.map((p) => ({ label: name(p.platform), value: p.spend, color: PLATFORMS[p.platform]?.color }))} />
                    </ChartCard>
                </div>
                <p className="text-sm text-muted">{tr('ROAS here covers all sales of the website, not only those from ads. The platforms count differently, so their own ROAS will not match.')}</p>
                <Card title={tr('Entries')} flush>
                    {spend.data.length ? <div className="overflow-x-auto"><table className="table">
                        <thead><tr><th>{tr('Date')}</th><th>{tr('Website')}</th><th>{tr('Platform')}</th><th>{tr('Campaign')}</th><th className="num">{tr('Amount')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                        <tbody>{spend.data.map((s) => (
                            <tr key={s.id}><td className="whitespace-nowrap">{day(s.date)}</td><td>{s.website}</td><td>{s.platform === 'other' ? tr('Other') : <PlatformTag platform={s.platform} />}</td><td>{s.campaign || <span className="text-muted">{tr('Whole platform')}</span>}</td><td className="num">{money(s.amount, s.currency)}</td>
                                <td className="text-right"><Button manage small variant="ghost" onClick={() => setRemoving({ url: `/ad-spend/${s.id}`, title: tr('Delete this entry?') })}>{tr('Delete')}</Button></td></tr>
                        ))}</tbody>
                    </table></div> : <EmptyState icon="chart" title={tr('No spend in this period')}>{tr('Add it by hand, or import a report from the platform.')}</EmptyState>}
                    <Pagination page={spend} />
                </Card>
                <Card title={tr('Exchange rates')} description={tr('Each rate applies from its date until the next one.')} actions={<Button manage small onClick={() => addRate()}>{tr('Add rate')}</Button>} flush>
                    {rates.length ? <div className="overflow-x-auto"><table className="table">
                        <thead><tr><th>{tr('From')}</th><th>{tr('Rate')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                        <tbody>{rates.map((x) => <tr key={x.id}><td className="whitespace-nowrap">{day(x.date)} {x.date.slice(0, 4)}</td><td>1 {x.currency} = {x.rate} {x.quote}</td><td className="text-right"><Button manage small variant="ghost" onClick={() => setRemoving({ url: `/ad-spend/rates/${x.id}`, title: tr('Delete this rate?') })}>{tr('Delete')}</Button></td></tr>)}</tbody>
                    </table></div> : <p className="px-5 pb-5 text-sm text-muted">{tr('Only needed when spend and sales are in different currencies.')}</p>}
                </Card>
            </div>
            <Dialog open={dialog === 'spend'} onClose={close} title={tr('Add spend')}>{site && <SpendForm site={site.id} currency={filters.currency} today={today} onDone={close} />}</Dialog>
            <Dialog open={dialog === 'import'} onClose={close} title={tr('Import CSV')}>{site && <ImportForm site={site.id} onDone={close} />}</Dialog>
            <Dialog open={dialog === 'rate'} onClose={close} title={tr('Add rate')}><RateForm preset={{ currency: 'USD', quote: filters.currency === 'USD' ? '' : filters.currency, date: filters.from, ...preset }} onDone={close} /></Dialog>
            <Confirm open={removing !== null} onClose={() => setRemoving(null)} title={removing?.title ?? ''} onConfirm={() => router.delete(removing!.url, { preserveScroll: true, onFinish: () => setRemoving(null) })}>{tr('The report changes at once.')}</Confirm>
        </>
    );
}

const Buttons = ({ onDone, busy, action }: { onDone: () => void; busy: boolean; action: string }) => <div className="flex justify-end gap-2 pt-2"><Button onClick={onDone}>{tr('Cancel')}</Button><Button type="submit" variant="primary" busy={busy}>{action}</Button></div>;

function SiteField({ value, onChange, error }: { value: number; onChange: (id: number) => void; error?: string }) {
    const { websites } = usePage().props.app;
    return <Field label={tr('Website')} error={error}><select className="input" value={value} onChange={(e) => onChange(Number(e.target.value))}>{websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>;
}

function SpendForm({ site, currency, today, onDone }: { site: number; currency: string; today: string; onDone: () => void }) {
    const form = useForm({ website_id: site, date: today, platform: 'meta', campaign: '', currency, amount: '' });
    const { data: d, errors } = form;
    return (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/ad-spend', { preserveScroll: true, onSuccess: onDone }); }}>
            <SiteField value={d.website_id} onChange={(id) => form.setData('website_id', id)} error={errors.website_id} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={tr('Date')} error={errors.date}><input type="date" required className="input" value={d.date} onChange={(e) => form.setData('date', e.target.value)} /></Field>
                <Field label={tr('Platform')} error={errors.platform}><select className="input" value={d.platform} onChange={(e) => form.setData('platform', e.target.value)}>{['meta', 'google_ads', 'tiktok', 'snapchat', 'other'].map((p) => <option key={p} value={p}>{name(p)}</option>)}</select></Field>
                <Field label={tr('Amount')} error={errors.amount}><input type="number" required min={0} step="0.01" className="input" value={d.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Field label={tr('Currency')} error={errors.currency}><input required maxLength={3} pattern="[A-Z]{3}" className="input uppercase" value={d.currency} onChange={(e) => form.setData('currency', e.target.value.toUpperCase())} /></Field>
            </div>
            <Field label={tr('Campaign')} optional error={errors.campaign} help={tr('Saving the same day, platform and campaign again replaces the amount.')}><input maxLength={150} className="input" value={d.campaign} onChange={(e) => form.setData('campaign', e.target.value)} /></Field>
            <Buttons onDone={onDone} busy={form.processing} action={tr('Save')} />
        </form>
    );
}

function ImportForm({ site, onDone }: { site: number; onDone: () => void }) {
    const form = useForm<{ website_id: number; file: File | null }>({ website_id: site, file: null });
    return (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/ad-spend/import', { preserveScroll: true, onSuccess: onDone }); }}>
            <SiteField value={form.data.website_id} onChange={(id) => form.setData('website_id', id)} error={form.errors.website_id} />
            <Field label={tr('CSV file')} error={form.errors.file} help={tr('Importing the same days again replaces their amounts. If any line is wrong, nothing is saved.')}><input type="file" accept=".csv,text/csv" required className="input" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} /></Field>
            <div className="space-y-2 text-sm"><p>{tr('The first line names the columns. campaign and currency are optional.')}</p><Code>{'date,platform,campaign,currency,amount\n2026-12-01,meta,Winter offer,USD,25.50\n2026-12-01,google_ads,,BDT,3000'}</Code></div>
            <Buttons onDone={onDone} busy={form.processing} action={tr('Import')} />
        </form>
    );
}

function RateForm({ preset, onDone }: { preset: { currency: string; quote: string; date: string }; onDone: () => void }) {
    const form = useForm({ ...preset, rate: '' });
    const { data: d, errors } = form;
    const code = (key: 'currency' | 'quote', label: string) => <Field label={label} error={errors[key]}><input required maxLength={3} pattern="[A-Z]{3}" className="input uppercase" value={d[key]} onChange={(e) => form.setData(key, e.target.value.toUpperCase())} /></Field>;
    return (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/ad-spend/rates', { preserveScroll: true, onSuccess: onDone }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                {code('currency', tr('From currency'))}{code('quote', tr('To currency'))}
                <Field label={tr('Applies from')} error={errors.date}><input type="date" required className="input" value={d.date} onChange={(e) => form.setData('date', e.target.value)} /></Field>
                <Field label={tr('1 {0} equals', d.currency || '…')} error={errors.rate}><input type="number" required min={0} step="any" className="input" value={d.rate} onChange={(e) => form.setData('rate', e.target.value)} /></Field>
            </div>
            <Buttons onDone={onDone} busy={form.processing} action={tr('Save')} />
        </form>
    );
}
