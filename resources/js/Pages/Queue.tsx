import { Head, router, usePoll } from '@inertiajs/react';
import { Badge, Button, Card, EmptyState, Notice, PageHeader } from '@/components/ui';
import { ago, dateTime, number } from '@/lib';
import { tr, tx } from '@/i18n';

type Status = {
    driver: string; worker_seen_at: string | null; scheduler_seen_at: string | null; backlog: number; retrying: number;
    queues: { connection: string; queue: string; reachable: boolean; pending: number; delayed: number; reserved: number; oldest_at: string | null }[];
    failed_jobs: { uuid: string; name: string; connection: string; queue: string; error: string; failed_at: string }[];
};

const recent = (at: string | null, seconds: number) => at !== null && Date.now() - new Date(at).getTime() < seconds * 1000;

export default function Queue({ status: s }: { status: Status }) {
    usePoll(5000, { only: ['status'] });
    const worker = s.driver === 'sync' || recent(s.worker_seen_at, 90);
    const scheduler = recent(s.scheduler_seen_at, 180);
    const health = [
        { name: tr('Queue worker'), ok: worker, detail: s.driver === 'sync' ? tr('Not used with the sync driver') : s.worker_seen_at ? tr('Last seen {0}', ago(s.worker_seen_at)) : tr('Never seen'), fix: 'php artisan queue:work' },
        { name: tr('Scheduler'), ok: scheduler, detail: s.scheduler_seen_at ? tr('Last ran {0}', ago(s.scheduler_seen_at)) : tr('Never ran'), fix: 'php artisan schedule:work' },
    ];
    return (
        <>
            <Head title={tr('Queue')} />
            <PageHeader title={tr('Queue')} description={tr('Driver: {0}. Updates every 5 seconds.', s.driver)} />
            <div className="space-y-5">
                {health.filter((h) => !h.ok).map((h) => <Notice key={h.name} tone="warn">{tx('{0} {1} Start it with {2}.', <strong className="font-medium">{tr('{0} is not running.', h.name)}</strong>, h.fix.includes('schedule') ? tr('Lost jobs are not recovered and retention is not applied.') : tr('Events are stored but not sent.'), <code>{h.fix}</code>)}</Notice>)}
                <section className="card grid grid-cols-2 gap-px overflow-hidden bg-line md:grid-cols-4">
                    {health.map((h) => <div key={h.name} className="bg-surface p-4"><p className="mb-2 text-[0.8125rem] text-muted">{h.name}</p><Badge tone={h.ok ? 'good' : 'warn'} icon={h.ok ? 'check' : 'alert'}>{h.ok ? tr('Running') : tr('Not running')}</Badge><p className="mt-2 text-xs text-muted">{h.detail}</p></div>)}
                    <div className="bg-surface p-4"><p className="text-[0.8125rem] text-muted">{tr('Events in progress')}</p><p className="mt-1 text-2xl font-semibold">{number(s.backlog)}</p></div>
                    <div className="bg-surface p-4"><p className="text-[0.8125rem] text-muted">{tr('Deliveries waiting to retry')}</p><p className="mt-1 text-2xl font-semibold">{number(s.retrying)}</p></div>
                </section>
                <Card title={tr('Queues')} flush>
                    <div className="overflow-x-auto"><table className="table">
                        <thead><tr><th>{tr('Connection')}</th><th>{tr('Queue')}</th><th>{tr('State')}</th><th className="num">{tr('Waiting')}</th><th className="num">{tr('Delayed')}</th><th className="num">{tr('Running')}</th><th>{tr('Oldest waiting job')}</th></tr></thead>
                        <tbody>{s.queues.map((q) => <tr key={q.connection + q.queue}><td>{q.connection}</td><td>{q.queue}</td><td>{q.reachable ? <Badge tone="good" icon="check">{tr('Reachable')}</Badge> : <Badge tone="bad" icon="close">{tr('Unreachable')}</Badge>}</td><td className="num">{number(q.pending)}</td><td className="num">{number(q.delayed)}</td><td className="num">{number(q.reserved)}</td><td className="text-muted">{q.oldest_at ? ago(q.oldest_at) : '—'}</td></tr>)}</tbody>
                    </table></div>
                </Card>
                <Card title={tr('Failed jobs')} description={tr('Jobs that crashed. Deliveries refused by a platform are under Failed events.')} flush>
                    {s.failed_jobs.length ? (
                        <div className="overflow-x-auto"><table className="table">
                            <thead><tr><th>{tr('Job')}</th><th>{tr('Error')}</th><th>{tr('Failed')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                            <tbody>{s.failed_jobs.map((j) => (
                                <tr key={j.uuid}><td className="font-medium">{j.name}<span className="block text-xs font-normal text-muted">{j.connection} · {j.queue}</span></td><td className="max-w-lg break-words">{j.error}</td><td className="whitespace-nowrap text-muted">{dateTime(j.failed_at)}</td>
                                    <td><span className="flex gap-2"><Button manage small onClick={() => router.post(`/queue/failed/${j.uuid}/retry`, {}, { preserveScroll: true })}>{tr('Retry')}</Button><Button manage small variant="ghost" onClick={() => router.delete(`/queue/failed/${j.uuid}`, { preserveScroll: true })}>{tr('Remove')}</Button></span></td></tr>
                            ))}</tbody>
                        </table></div>
                    ) : <EmptyState icon="check" title={tr('No failed jobs')} />}
                </Card>
            </div>
        </>
    );
}
