import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { useFilters, WebsiteSelect } from '@/components/filters';
import { Badge, EmptyState, PageHeader, Switch } from '@/components/ui';
import { ago, number } from '@/lib';
import { tr } from '@/i18n';

type Row = { website_id: number; website: string; event_name: string; total: number; delivered: number; failed: number; browser: number; server: number; last_seen: string | null; enabled: boolean };

export default function Manager({ events, websiteId, standardEvents }: { events: Row[]; websiteId: number | null; standardEvents: string[] }) {
    const { apply, loading } = useFilters('/events', { website_id: websiteId });
    const [search, setSearch] = useState('');
    const [busy, setBusy] = useState<string | null>(null);
    const rows = events.filter((e) => e.event_name.toLowerCase().includes(search.toLowerCase()));
    return (
        <>
            <Head title={tr('Event manager')} />
            <PageHeader title={tr('Event manager')} description={tr('Events each website sent in the last 30 days. Switch one off to stop collecting it; to stop it for a single platform, use event mapping.')} />
            <div className="mb-4 flex flex-wrap gap-2">
                <input type="search" aria-label={tr('Filter events')} placeholder={tr('Filter events')} value={search} onChange={(e) => setSearch(e.target.value)} className="input w-full sm:w-64" />
                <WebsiteSelect value={websiteId} onChange={(v) => apply({ website_id: v ? Number(v) : null })} />
            </div>
            <div className={`card overflow-x-auto transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {rows.length ? (
                    <table className="table">
                        <thead><tr><th>{tr('Event')}</th><th>{tr('Website')}</th><th className="num">{tr('Events')}</th><th className="num">{tr('Browser')}</th><th className="num">{tr('Server')}</th><th className="num">{tr('Delivered')}</th><th className="num">{tr('Failed')}</th><th>{tr('Last received')}</th><th>{tr('Collect')}</th></tr></thead>
                        <tbody>
                            {rows.map((e) => {
                                const key = `${e.website_id}|${e.event_name}`;
                                return (
                                    <tr key={key}>
                                        <td><span className="flex items-center gap-2"><Link href={`/logs?website_id=${e.website_id}&event_name=${encodeURIComponent(e.event_name)}`} className="font-medium hover:underline">{e.event_name}</Link>{!standardEvents.includes(e.event_name) && <Badge>{tr('Custom')}</Badge>}</span></td>
                                        <td>{e.website}</td>
                                        <td className="num">{number(e.total)}</td><td className="num">{number(e.browser)}</td><td className="num">{number(e.server)}</td>
                                        <td className="num">{number(e.delivered)}</td><td className={`num ${e.failed ? 'text-bad' : ''}`}>{number(e.failed)}</td>
                                        <td className="whitespace-nowrap text-muted">{ago(e.last_seen)}</td>
                                        <td><Switch label={tr('Collect {0} from {1}', e.event_name, e.website)} checked={e.enabled} disabled={busy === key}
                                            onChange={() => router.post(`/websites/${e.website_id}/events/toggle`, { event_name: e.event_name }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(key), onFinish: () => setBusy(null) })} /></td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                ) : <EmptyState icon="bolt" title={events.length ? tr('No event has that name') : tr('No events in the last 30 days')}>{events.length ? tr('Check the spelling or clear the filter.') : tr('Events are listed here as soon as a website sends them.')}</EmptyState>}
            </div>
        </>
    );
}
