import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { EventDrawer } from '@/components/events';
import { FilterSelect, PlatformSelect, useFilters, WebsiteSelect } from '@/components/filters';
import { Badge, Button, Card, EmptyState, PageHeader, Pagination, PlatformTag } from '@/components/ui';
import { ago, dateTime, number } from '@/lib';
import type { Page } from '@/types';
import { tr } from '@/i18n';

type Failure = { id: number; website: string; platform: string; error_code: string | null; error: string; is_retryable: boolean; attempts: number; failed_at: string; resolution: string | null; event: { id: string; name: string; event_id: string } };
type Filters = { website_id: number | null; platform: string | null; state: 'open' | 'resolved' };

export default function Failed({ filters, failures, summary }: { filters: Filters; failures: Page<Failure>; summary: { provider: string; error_code: string | null; total: number; message: string }[] }) {
    const { apply, loading } = useFilters('/failed', filters);
    const [selected, setSelected] = useState<number[]>([]);
    const [open, setOpen] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const isOpen = filters.state === 'open';
    const ids = failures.data.map((f) => f.id);
    const all = ids.length > 0 && ids.every((id) => selected.includes(id));
    const act = (action: 'retry' | 'dismiss', list: number[]) => router.post(`/failed/${action}`, { ids: list }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setSelected([]) });
    return (
        <>
            <Head title={tr('Failed events')} />
            <PageHeader title={tr('Failed events')} description={tr('Deliveries a platform refused, or that ran out of automatic retries. Fix the cause, then retry.')} />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <FilterSelect label={tr('State')} value={filters.state} onChange={(state) => { setSelected([]); apply({ state: state as Filters['state'] }); }} options={[{ value: 'open', label: tr('Needs attention') }, { value: 'resolved', label: tr('Resolved') }]} />
                <WebsiteSelect value={filters.website_id} onChange={(v) => { setSelected([]); apply({ website_id: v ? Number(v) : null }); }} />
                <PlatformSelect value={filters.platform} onChange={(v) => { setSelected([]); apply({ platform: v || null }); }} />
                {selected.length > 0 && (
                    <span className="flex items-center gap-2 sm:ml-auto"><span className="text-sm text-muted">{tr('{0} selected', selected.length)}</span>
                        <Button manage variant="primary" icon="refresh" busy={busy} onClick={() => act('retry', selected)}>{tr('Retry')}</Button><Button manage disabled={busy} onClick={() => act('dismiss', selected)}>{tr('Dismiss')}</Button></span>
                )}
            </div>
            {isOpen && summary.length > 0 && (
                <Card title={tr('Most common causes')} className="mb-5">
                    <ul className="space-y-3 text-sm">
                        {summary.map((s) => (
                            <li key={`${s.provider}${s.error_code}`} className="grid gap-x-4 gap-y-0.5 sm:grid-cols-[8rem_1fr_auto]">
                                <PlatformTag platform={s.provider} /><span className="min-w-0 break-words"><code className="mr-2">{s.error_code}</code><span className="text-muted">{s.message.slice(0, 220)}</span></span><span className="tabular-nums">{number(s.total)}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            <div className={`card overflow-hidden transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {failures.data.length ? (
                    <div className="overflow-x-auto">
                        <table className="table">
                            <thead><tr>{isOpen && <th className="w-10"><input type="checkbox" aria-label={tr('Select all on this page')} checked={all} onChange={() => setSelected(all ? [] : ids)} /></th>}<th>{tr('Event')}</th><th>{tr('Website')}</th><th>{tr('Platform')}</th><th>{tr('Error')}</th><th className="num">{tr('Attempts')}</th><th>{tr('Failed')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                            <tbody>
                                {failures.data.map((f) => (
                                    <tr key={f.id}>
                                        {isOpen && <td><input type="checkbox" aria-label={tr('Select {0} {1}', f.event.name, f.event.event_id)} checked={selected.includes(f.id)} onChange={() => setSelected(selected.includes(f.id) ? selected.filter((i) => i !== f.id) : [...selected, f.id])} /></td>}
                                        <td className="max-w-56"><button className="block text-left font-medium hover:underline" onClick={() => setOpen(f.event.id)}>{f.event.name}</button><span className="block truncate font-mono text-xs text-muted">{f.event.event_id}</span></td>
                                        <td>{f.website}</td>
                                        <td><PlatformTag platform={f.platform} /></td>
                                        <td className="max-w-md"><p className="line-clamp-2 break-words" title={f.error}>{f.error}</p><p className="mt-1 flex gap-1.5">{f.error_code && <code className="text-xs text-muted">{f.error_code}</code>}{f.is_retryable && <Badge tone="warn">{tr('Temporary')}</Badge>}{f.resolution && <Badge>{f.resolution}</Badge>}</p></td>
                                        <td className="num">{f.attempts}</td>
                                        <td className="whitespace-nowrap text-muted" title={dateTime(f.failed_at)}>{ago(f.failed_at)}</td>
                                        <td>{isOpen && <Button manage small disabled={busy} onClick={() => act('retry', [f.id])}>{tr('Retry')}</Button>}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : <EmptyState icon="check" title={isOpen ? tr('Nothing needs attention') : tr('Nothing resolved yet')}>{isOpen ? tr('Deliveries that fail for good are listed here.') : undefined}</EmptyState>}
                <Pagination page={failures} />
            </div>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
        </>
    );
}
