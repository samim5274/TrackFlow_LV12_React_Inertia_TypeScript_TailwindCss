import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { EventDrawer, EventTable } from '@/components/events';
import { FilterSelect, PlatformSelect, SearchBox, useFilters, WebsiteSelect } from '@/components/filters';
import { Icon } from '@/components/icons';
import { Button, Confirm, EmptyState, PageHeader, Pagination } from '@/components/ui';
import { clean } from '@/lib';
import type { EventRow, Page } from '@/types';
import { tr } from '@/i18n';

type Filters = { search: string; website_id: string; platform: string; event_name: string; status: string; source: string; test: string; from: string; to: string; sort: string };

export default function Logs({ filters, events, eventNames }: { filters: Filters; events: Page<EventRow>; eventNames: string[] }) {
    const { apply, loading } = useFilters('/logs', filters);
    const [open, setOpen] = useState<string | null>(null);
    const [prune, setPrune] = useState(false);
    const [busy, setBusy] = useState(false);
    const active = Object.entries(filters).some(([k, v]) => v && k !== 'sort');
    const query = new URLSearchParams(clean(filters) as Record<string, string>).toString();
    return (
        <>
            <Head title={tr('Event logs')} />
            <PageHeader title={tr('Event logs')} description={tr('Every event received, with what each platform answered. Personal data is masked.')}
                actions={<><a href={`/logs/export${query ? `?${query}` : ''}`} className="btn btn-secondary"><Icon name="download" />{tr('Export CSV')}</a><Button manage onClick={() => setPrune(true)}>{tr('Apply retention')}</Button></>} />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <SearchBox value={filters.search} onSearch={(search) => apply({ search })} placeholder={tr('Event ID or name starts with')} />
                <WebsiteSelect value={filters.website_id} onChange={(website_id) => apply({ website_id })} />
                <PlatformSelect value={filters.platform} onChange={(platform) => apply({ platform })} />
                <FilterSelect label={tr('Event')} all={tr('All events')} value={filters.event_name} onChange={(event_name) => apply({ event_name })} options={[...new Set([...eventNames, ...(filters.event_name ? [filters.event_name] : [])])].map((n) => ({ value: n, label: n }))} />
                <FilterSelect label={tr('Status')} all={tr('Any status')} value={filters.status} onChange={(status) => apply({ status })} options={[['delivered', tr('Delivered')], ['partial', tr('Partly delivered')], ['failed', tr('Failed')], ['processing', tr('Processing')], ['queued', tr('Queued')], ['stored', tr('Stored')], ['processed', tr('No destination')]].map(([value, label]) => ({ value, label }))} />
                <FilterSelect label={tr('Source')} all={tr('Any source')} value={filters.source} onChange={(source) => apply({ source })} options={[{ value: 'browser', label: tr('Browser') }, { value: 'server', label: tr('Server') }]} />
                <FilterSelect label={tr('Test events')} all={tr('Live and test')} value={filters.test} onChange={(test) => apply({ test })} options={[{ value: 'hide', label: tr('Live only') }, { value: 'only', label: tr('Test only') }]} />
                <input type="date" aria-label={tr('From')} value={filters.from} onChange={(e) => apply({ from: e.target.value })} className="input min-w-0 flex-[1_1_40%] sm:w-auto sm:flex-none" />
                <input type="date" aria-label={tr('To')} value={filters.to} min={filters.from} onChange={(e) => apply({ to: e.target.value })} className="input min-w-0 flex-[1_1_40%] sm:w-auto sm:flex-none" />
                <FilterSelect label={tr('Sort')} value={filters.sort || '-received_at'} onChange={(sort) => apply({ sort })} options={[{ value: '-received_at', label: tr('Newest first') }, { value: 'received_at', label: tr('Oldest first') }, { value: 'event_name', label: tr('Event A–Z') }, { value: '-event_name', label: tr('Event Z–A') }]} />
                {active && <Button variant="ghost" onClick={() => router.get('/logs')}>{tr('Clear filters')}</Button>}
            </div>
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
                {events.data.length ? <EventTable events={events.data} onOpen={setOpen} /> : (
                    <EmptyState icon="list" title={active ? tr('No events match these filters') : tr('No events yet')}>{active ? tr('Remove a filter to see more.') : tr('Install the snippet on a website or send a test event.')}</EmptyState>
                )}
                <Pagination page={events} />
            </div>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
            <Confirm open={prune} onClose={() => setPrune(false)} busy={busy} action={tr('Apply now')} title={tr('Apply retention now?')}
                onConfirm={() => router.post('/logs/prune', {}, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setPrune(false); } })}>{tr('Events, identities and logs older than each website’s retention period are deleted permanently. This also runs every night. Daily totals are kept.')}</Confirm>
        </>
    );
}
