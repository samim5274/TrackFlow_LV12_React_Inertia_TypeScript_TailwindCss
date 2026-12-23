import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { EventDrawer, EventTable } from '@/components/events';
import { FilterSelect, PlatformSelect, SearchBox, useFilters, WebsiteSelect } from '@/components/filters';
import { Icon } from '@/components/icons';
import { Button, Confirm, EmptyState, PageHeader, Pagination } from '@/components/ui';
import { clean } from '@/lib';
import type { EventRow, Page } from '@/types';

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
            <Head title="Event logs" />
            <PageHeader title="Event logs" description="Every event received, with what each platform answered. Personal data is masked."
                actions={<><a href={`/logs/export${query ? `?${query}` : ''}`} className="btn btn-secondary"><Icon name="download" />Export CSV</a><Button manage onClick={() => setPrune(true)}>Apply retention</Button></>} />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <SearchBox value={filters.search} onSearch={(search) => apply({ search })} placeholder="Event ID or name starts with" />
                <WebsiteSelect value={filters.website_id} onChange={(website_id) => apply({ website_id })} />
                <PlatformSelect value={filters.platform} onChange={(platform) => apply({ platform })} />
                <FilterSelect label="Event" all="All events" value={filters.event_name} onChange={(event_name) => apply({ event_name })} options={[...new Set([...eventNames, ...(filters.event_name ? [filters.event_name] : [])])].map((n) => ({ value: n, label: n }))} />
                <FilterSelect label="Status" all="Any status" value={filters.status} onChange={(status) => apply({ status })} options={[['delivered', 'Delivered'], ['partial', 'Partly delivered'], ['failed', 'Failed'], ['processing', 'Processing'], ['queued', 'Queued'], ['stored', 'Stored'], ['processed', 'No destination']].map(([value, label]) => ({ value, label }))} />
                <FilterSelect label="Source" all="Any source" value={filters.source} onChange={(source) => apply({ source })} options={[{ value: 'browser', label: 'Browser' }, { value: 'server', label: 'Server' }]} />
                <FilterSelect label="Test events" all="Live and test" value={filters.test} onChange={(test) => apply({ test })} options={[{ value: 'hide', label: 'Live only' }, { value: 'only', label: 'Test only' }]} />
                <input type="date" aria-label="From" value={filters.from} onChange={(e) => apply({ from: e.target.value })} className="input min-w-0 flex-[1_1_40%] sm:w-auto sm:flex-none" />
                <input type="date" aria-label="To" value={filters.to} min={filters.from} onChange={(e) => apply({ to: e.target.value })} className="input min-w-0 flex-[1_1_40%] sm:w-auto sm:flex-none" />
                <FilterSelect label="Sort" value={filters.sort || '-received_at'} onChange={(sort) => apply({ sort })} options={[{ value: '-received_at', label: 'Newest first' }, { value: 'received_at', label: 'Oldest first' }, { value: 'event_name', label: 'Event A–Z' }, { value: '-event_name', label: 'Event Z–A' }]} />
                {active && <Button variant="ghost" onClick={() => router.get('/logs')}>Clear filters</Button>}
            </div>
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
                {events.data.length ? <EventTable events={events.data} onOpen={setOpen} /> : (
                    <EmptyState icon="list" title={active ? 'No events match these filters' : 'No events yet'}>{active ? 'Remove a filter to see more.' : 'Install the snippet on a website or send a test event.'}</EmptyState>
                )}
                <Pagination page={events} />
            </div>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
            <Confirm open={prune} onClose={() => setPrune(false)} busy={busy} action="Apply now" title="Apply retention now?"
                onConfirm={() => router.post('/logs/prune', {}, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setPrune(false); } })}>
                Events, identities and logs older than each website&rsquo;s retention period are deleted permanently. This also runs every night. Daily totals are kept.
            </Confirm>
        </>
    );
}
