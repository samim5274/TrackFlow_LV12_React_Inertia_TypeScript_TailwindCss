import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FilterSelect, SearchBox, useFilters } from '@/components/filters';
import { Badge, Button, Dialog, EmptyState, Field, PageHeader, Pagination } from '@/components/ui';
import { ago, number } from '@/lib';
import { timezones } from '@/timezones';
import type { Page } from '@/types';

type Row = { id: number; name: string; domain: string; is_active: boolean; pixels_count: number; events_today: number; last_event_at: string | null };

export default function Websites({ websites, filters, defaults }: { websites: Page<Row>; filters: { search: string; status: string; sort: string }; defaults: { timezone: string; currency: string } }) {
    const { apply, loading } = useFilters('/websites', filters);
    const [adding, setAdding] = useState(false);
    const form = useForm({ name: '', url: '', description: '', ...defaults });
    const add = <Button manage variant="primary" icon="plus" onClick={() => setAdding(true)}>Add website</Button>;
    return (
        <>
            <Head title="Websites" />
            <PageHeader title="Websites" description="Each website has its own keys, domains, events and settings." actions={add} />
            <div className="mb-4 flex flex-wrap gap-2">
                <SearchBox value={filters.search} onSearch={(search) => apply({ search })} placeholder="Name or domain" />
                <FilterSelect label="Status" all="Any status" value={filters.status} onChange={(status) => apply({ status })} options={[{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]} />
                <FilterSelect label="Sort" value={filters.sort} onChange={(sort) => apply({ sort })} options={[{ value: 'name', label: 'Name A–Z' }, { value: '-name', label: 'Name Z–A' }, { value: '-last_event_at', label: 'Latest activity' }, { value: '-created_at', label: 'Newest' }]} />
            </div>
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {websites.data.length ? (
                    <div className="overflow-x-auto"><table className="table">
                        <thead><tr><th>Website</th><th>Status</th><th className="num">Pixels</th><th className="num">Events, last 24 h</th><th>Last event</th></tr></thead>
                        <tbody>{websites.data.map((w) => (
                            <tr key={w.id} className="hover:bg-sunken/50">
                                <td><Link href={`/websites/${w.id}`} className="font-medium hover:underline">{w.name}</Link><span className="block text-xs text-muted">{w.domain}</span></td>
                                <td>{w.is_active ? <Badge tone="good" icon="check">Active</Badge> : <Badge icon="minus">Inactive</Badge>}</td>
                                <td className="num">{w.pixels_count}</td><td className="num">{number(w.events_today)}</td><td className="text-muted">{ago(w.last_event_at)}</td>
                            </tr>
                        ))}</tbody>
                    </table></div>
                ) : filters.search || filters.status ? <EmptyState icon="globe" title="No website matches">Try another name or clear the status filter.</EmptyState>
                    : <EmptyState icon="globe" title="Add your first website" action={add}>You get a snippet to paste into its pages.</EmptyState>}
                <Pagination page={websites} />
            </div>
            <Dialog open={adding} onClose={() => setAdding(false)} title="Add website">
                <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, currency: d.currency.toUpperCase() })); form.post('/websites'); }}>
                    <Field label="Name" error={form.errors.name}><input className="input" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="URL" error={form.errors.url} help="Its domain is added to the allowlist. www and the bare domain both work."><input className="input" required placeholder="https://shop.example.com" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} /></Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Timezone" error={form.errors.timezone}><select className="input" value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value)}>{timezones(form.data.timezone).map((t) => <option key={t}>{t}</option>)}</select></Field>
                        <Field label="Default currency" error={form.errors.currency}><input className="input uppercase" required maxLength={3} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)} /></Field>
                    </div>
                    <Field label="Description" optional error={form.errors.description}><textarea className="input" rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    <div className="flex justify-end gap-2 pt-2"><Button onClick={() => setAdding(false)}>Cancel</Button><Button type="submit" variant="primary" busy={form.processing}>Add website</Button></div>
                </form>
            </Dialog>
        </>
    );
}
