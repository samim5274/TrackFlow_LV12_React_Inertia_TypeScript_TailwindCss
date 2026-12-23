import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { useFilters, WebsiteSelect } from '@/components/filters';
import { Badge, EmptyState, PageHeader, Switch } from '@/components/ui';
import { ago, number } from '@/lib';

type Row = { website_id: number; website: string; event_name: string; total: number; delivered: number; failed: number; browser: number; server: number; last_seen: string | null; enabled: boolean };

export default function Manager({ events, websiteId, standardEvents }: { events: Row[]; websiteId: number | null; standardEvents: string[] }) {
    const { apply, loading } = useFilters('/events', { website_id: websiteId });
    const [search, setSearch] = useState('');
    const [busy, setBusy] = useState<string | null>(null);
    const rows = events.filter((e) => e.event_name.toLowerCase().includes(search.toLowerCase()));
    return (
        <>
            <Head title="Event manager" />
            <PageHeader title="Event manager" description="Events each website sent in the last 30 days. Switch one off to stop collecting it; to stop it for a single platform, use event mapping." />
            <div className="mb-4 flex flex-wrap gap-2">
                <input type="search" aria-label="Filter events" placeholder="Filter events" value={search} onChange={(e) => setSearch(e.target.value)} className="input w-full sm:w-64" />
                <WebsiteSelect value={websiteId} onChange={(v) => apply({ website_id: v ? Number(v) : null })} />
            </div>
            <div className={`card overflow-x-auto transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {rows.length ? (
                    <table className="table">
                        <thead><tr><th>Event</th><th>Website</th><th className="num">Events</th><th className="num">Browser</th><th className="num">Server</th><th className="num">Delivered</th><th className="num">Failed</th><th>Last received</th><th>Collect</th></tr></thead>
                        <tbody>
                            {rows.map((e) => {
                                const key = `${e.website_id}|${e.event_name}`;
                                return (
                                    <tr key={key}>
                                        <td><span className="flex items-center gap-2"><Link href={`/logs?website_id=${e.website_id}&event_name=${encodeURIComponent(e.event_name)}`} className="font-medium hover:underline">{e.event_name}</Link>{!standardEvents.includes(e.event_name) && <Badge>Custom</Badge>}</span></td>
                                        <td>{e.website}</td>
                                        <td className="num">{number(e.total)}</td><td className="num">{number(e.browser)}</td><td className="num">{number(e.server)}</td>
                                        <td className="num">{number(e.delivered)}</td><td className={`num ${e.failed ? 'text-bad' : ''}`}>{number(e.failed)}</td>
                                        <td className="whitespace-nowrap text-muted">{ago(e.last_seen)}</td>
                                        <td><Switch label={`Collect ${e.event_name} from ${e.website}`} checked={e.enabled} disabled={busy === key}
                                            onChange={() => router.post(`/websites/${e.website_id}/events/toggle`, { event_name: e.event_name }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(key), onFinish: () => setBusy(null) })} /></td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                ) : <EmptyState icon="bolt" title={events.length ? 'No event has that name' : 'No events in the last 30 days'}>{events.length ? 'Check the spelling or clear the filter.' : 'Events are listed here as soon as a website sends them.'}</EmptyState>}
            </div>
        </>
    );
}
