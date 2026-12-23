import { router } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';
import { ago, dateTime, duration, errorMessage } from '@/lib';
import type { DeliveryDetail, EventDetail, EventRow } from '@/types';
import { Badge, Button, Confirm, CopyButton, Dialog, ErrorState, JsonView, Notice, PlatformTag, Skeleton, StatusBadge } from './ui';
import { tr } from '@/i18n';

export function EventTable({ events, onOpen }: { events: EventRow[]; onOpen: (id: string) => void }) {
    return (
        <div className="overflow-x-auto">
            <table className="table">
                <thead><tr><th>{tr('Event')}</th><th>{tr('Website')}</th><th>{tr('Source')}</th><th>{tr('Status')}</th><th>{tr('Platforms')}</th><th>{tr('Response')}</th><th className="num">{tr('Duration')}</th><th>{tr('Received')}</th></tr></thead>
                <tbody>
                    {events.map((e) => {
                        const error = e.deliveries.find((d) => d.error && d.status !== 'delivered');
                        return (
                            <tr key={e.id} className="hover:bg-sunken/50">
                                <td className="max-w-60">
                                    <button className="block max-w-full text-left font-medium hover:underline" onClick={() => onOpen(e.id)}>{e.event_name}</button>
                                    <span className="block truncate font-mono text-xs text-muted" title={e.event_id}>{e.event_id}</span>
                                </td>
                                <td>{e.website ?? '—'}</td>
                                <td><span className="flex items-center gap-1.5">{e.source === 'browser' ? tr('Browser') : tr('Server')}{e.is_test && <Badge>{tr('Test')}</Badge>}</span></td>
                                <td>
                                    <StatusBadge status={e.status} />
                                    {error && <p className="mt-1 max-w-64 truncate text-xs text-muted" title={error.error ?? ''}>{error.error}</p>}
                                </td>
                                <td>{e.deliveries.length ? <ul>{e.deliveries.map((d, i) => <li key={i} className="flex h-6 items-center"><PlatformTag platform={d.platform} /></li>)}</ul> : <span className="text-muted">—</span>}</td>
                                <td className="tabular-nums">{e.deliveries.length ? <ul>{e.deliveries.map((d, i) => <li key={i} className="h-6 leading-6">{d.http_status ?? '—'}</li>)}</ul> : '—'}</td>
                                <td className="num whitespace-nowrap">{duration(e.duration_ms)}</td>
                                <td className="whitespace-nowrap text-muted" title={dateTime(e.received_at)}>{ago(e.received_at)}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function Delivery({ delivery: d }: { delivery: DeliveryDetail }) {
    return (
        <li className="rounded-lg border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium"><PlatformTag platform={d.platform} /></span>
                <span className="flex gap-1.5">{d.is_test && <Badge>{tr('Test')}</Badge>}<StatusBadge status={d.status} /></span>
            </div>
            <p className="mt-1 text-sm break-all text-muted">{d.pixel}{d.mapped_event_name && tr(' · sent as {0}', d.mapped_event_name)}</p>
            {d.error && <p className={`mt-2 text-sm break-words ${d.status === 'failed' ? 'text-bad' : 'text-muted'}`}>{d.error_code && d.error_code !== 'skipped' && <code className="mr-1.5">{d.error_code}</code>}{d.error}</p>}
            <p className="mt-2 text-xs text-muted">
                {[tr('HTTP {0}', d.http_status ?? '—'), tr('{0} attempt{1}', d.attempts, d.attempts === 1 ? '' : 's'), duration(d.duration_ms), d.confirmation && `confirmation: ${d.confirmation}`, d.next_retry_at && tr('next try {0}', dateTime(d.next_retry_at))].filter(Boolean).join(' · ')}
            </p>
            {d.request && <details className="mt-3 text-sm"><summary className="font-medium">{tr('Request payload')}</summary><div className="mt-2"><JsonView value={d.request} /></div></details>}
            {d.response && <details className="mt-2 text-sm"><summary className="font-medium">{tr('Platform response')}</summary><div className="mt-2"><JsonView value={d.response} /></div></details>}
        </li>
    );
}

export function EventBody({ event }: { event: EventDetail }) {
    const steps = Object.entries(event.timeline).filter(([, at]) => at);
    const start = steps[0]?.[1];
    const blocks: [string, unknown][] = [[tr('User data (masked)'), event.user_data], [tr('Custom data'), event.custom_data], [tr('Context'), event.context], [tr('Consent'), event.consent]];
    return (
        <div className="space-y-6">
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt className="text-muted">{tr('Status')}</dt><dd><StatusBadge status={event.status} /></dd>
                <dt className="text-muted">{tr('Event ID')}</dt><dd className="font-mono text-xs leading-5 break-all">{event.event_id}</dd>
                <dt className="text-muted">{tr('Website')}</dt><dd>{event.website}</dd>
                <dt className="text-muted">{tr('Source')}</dt><dd>{event.source}, {event.action_source}</dd>
                <dt className="text-muted">{tr('Page')}</dt><dd className="break-all">{event.event_source_url ?? '—'}</dd>
                <dt className="text-muted">{tr('Event time')}</dt><dd>{dateTime(event.event_time)}</dd>
                {event.duplicate_count > 0 && <><dt className="text-muted">{tr('Duplicates')}</dt><dd>{tr('{0} ignored', event.duplicate_count)}</dd></>}
            </dl>
            <section>
                <h3 className="mb-2 text-sm font-semibold">{tr('Lifecycle')}</h3>
                <ol className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    {steps.map(([name, at]) => (
                        <li key={name}><span className="capitalize">{name}</span> <span className="text-muted tabular-nums">+{duration(new Date(at!).getTime() - new Date(start!).getTime())}</span></li>
                    ))}
                </ol>
            </section>
            <section>
                <h3 className="mb-2 text-sm font-semibold">{tr('Deliveries')}</h3>
                {event.deliveries.length ? <ul className="space-y-3">{event.deliveries.map((d) => <Delivery key={d.id} delivery={d} />)}</ul> : <Notice>{tr('No pixel received this event. The log below explains why.')}</Notice>}
            </section>
            {blocks.filter(([, v]) => v && Object.keys(v).length > 0).map(([title, value]) => (
                <section key={title}><h3 className="mb-2 text-sm font-semibold">{title}</h3><JsonView value={value} /></section>
            ))}
            <section>
                <h3 className="mb-2 text-sm font-semibold">{tr('Log')}</h3>
                <ol className="space-y-2 text-sm">
                    {event.logs.map((log) => (
                        <li key={log.id} className="border-l-2 pl-3" style={{ borderColor: log.level === 'error' ? 'var(--status-critical)' : log.level === 'warning' ? 'var(--status-warning)' : 'var(--line-strong)' }}>
                            <p className="break-words">{log.message}</p>
                            {Object.entries((log.context?.ignored as Record<string, string>) ?? {}).map(([pixel, reason]) => <p key={pixel} className="text-muted">{pixel}: {reason}</p>)}
                            <p className="text-xs text-muted">{dateTime(log.at)}</p>
                        </li>
                    ))}
                </ol>
            </section>
        </div>
    );
}

export function EventDrawer({ id, onClose }: { id: string | null; onClose: () => void }) {
    const [event, setEvent] = useState<EventDetail | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [confirm, setConfirm] = useState<'replay' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);

    const load = useCallback(() => {
        if (!id) return undefined;
        const controller = new AbortController();
        setError(null);
        axios.get<EventDetail>(`/logs/${id}`, { signal: controller.signal }).then((r) => setEvent(r.data)).catch((e) => !axios.isCancel(e) && setError(errorMessage(e)));
        return () => controller.abort();
    }, [id]);
    useEffect(() => {
        setEvent(null);
        return load();
    }, [load]);

    const act = (action: 'retry' | 'replay' | 'delete') => {
        const options = { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirm(null); }, onSuccess: () => (action === 'delete' ? onClose() : void load()) };
        if (action === 'delete') router.delete(`/logs/${id}`, options);
        else router.post(`/logs/${id}/${action}`, {}, options);
    };

    return (
        <>
            <Dialog open={id !== null} onClose={onClose} title={event?.event_name ?? tr('Event')} side>
                {error ? <ErrorState message={error} onRetry={load} /> : !event ? (
                    <div className="space-y-4" role="status" aria-label={tr('Loading event')}><Skeleton className="h-28 w-full" /><Skeleton className="h-5 w-40" /><Skeleton className="h-40 w-full" /><Skeleton className="h-24 w-full" /></div>
                ) : (
                    <>
                        <div className="mb-6 flex flex-wrap gap-2">
                            {event.deliveries.some((d) => d.status === 'failed') && <Button manage small icon="refresh" variant="primary" busy={busy} onClick={() => act('retry')}>{tr('Retry failed')}</Button>}
                            <Button manage small onClick={() => setConfirm('replay')}>{tr('Replay')}</Button>
                            <CopyButton value={event.event_id} label={tr('Copy event ID')} />
                            <Button manage small className="ml-auto text-bad" onClick={() => setConfirm('delete')}>{tr('Delete')}</Button>
                        </div>
                        <EventBody event={event} />
                    </>
                )}
            </Dialog>
            <Confirm open={confirm === 'replay'} onClose={() => setConfirm(null)} onConfirm={() => act('replay')} busy={busy} danger={false} action={tr('Replay event')} title={tr('Send this event again?')}>{tr('It goes to every active destination again, including those that already accepted it. The event ID stays the same, but platforms only remove duplicates for about 48 hours, so replaying an older event can count it twice.')}</Confirm>
            <Confirm open={confirm === 'delete'} onClose={() => setConfirm(null)} onConfirm={() => act('delete')} busy={busy} title={tr('Delete this event?')}>{tr('The event, its deliveries and its log are removed permanently. Platforms keep what they already received.')}</Confirm>
        </>
    );
}
