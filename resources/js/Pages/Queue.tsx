import { Head, router, usePoll } from '@inertiajs/react';
import { Badge, Button, Card, EmptyState, Notice, PageHeader } from '@/components/ui';
import { ago, dateTime, number } from '@/lib';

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
        { name: 'Queue worker', ok: worker, detail: s.driver === 'sync' ? 'Not used with the sync driver' : s.worker_seen_at ? `Last seen ${ago(s.worker_seen_at)}` : 'Never seen', fix: 'php artisan queue:work' },
        { name: 'Scheduler', ok: scheduler, detail: s.scheduler_seen_at ? `Last ran ${ago(s.scheduler_seen_at)}` : 'Never ran', fix: 'php artisan schedule:work' },
    ];
    return (
        <>
            <Head title="Queue" />
            <PageHeader title="Queue" description={`Driver: ${s.driver}. Updates every 5 seconds.`} />
            <div className="space-y-5">
                {health.filter((h) => !h.ok).map((h) => <Notice key={h.name} tone="warn"><strong className="font-medium">{h.name} is not running.</strong> {h.name === 'Scheduler' ? 'Lost jobs are not recovered and retention is not applied.' : 'Events are stored but not sent.'} Start it with <code>{h.fix}</code>.</Notice>)}
                <section className="card grid grid-cols-2 gap-px overflow-hidden bg-line md:grid-cols-4">
                    {health.map((h) => <div key={h.name} className="bg-surface p-4"><p className="mb-2 text-[0.8125rem] text-muted">{h.name}</p><Badge tone={h.ok ? 'good' : 'warn'} icon={h.ok ? 'check' : 'alert'}>{h.ok ? 'Running' : 'Not running'}</Badge><p className="mt-2 text-xs text-muted">{h.detail}</p></div>)}
                    <div className="bg-surface p-4"><p className="text-[0.8125rem] text-muted">Events in progress</p><p className="mt-1 text-2xl font-semibold">{number(s.backlog)}</p></div>
                    <div className="bg-surface p-4"><p className="text-[0.8125rem] text-muted">Deliveries waiting to retry</p><p className="mt-1 text-2xl font-semibold">{number(s.retrying)}</p></div>
                </section>
                <Card title="Queues" flush>
                    <div className="overflow-x-auto"><table className="table">
                        <thead><tr><th>Connection</th><th>Queue</th><th>State</th><th className="num">Waiting</th><th className="num">Delayed</th><th className="num">Running</th><th>Oldest waiting job</th></tr></thead>
                        <tbody>{s.queues.map((q) => <tr key={q.connection + q.queue}><td>{q.connection}</td><td>{q.queue}</td><td>{q.reachable ? <Badge tone="good" icon="check">Reachable</Badge> : <Badge tone="bad" icon="close">Unreachable</Badge>}</td><td className="num">{number(q.pending)}</td><td className="num">{number(q.delayed)}</td><td className="num">{number(q.reserved)}</td><td className="text-muted">{q.oldest_at ? ago(q.oldest_at) : '—'}</td></tr>)}</tbody>
                    </table></div>
                </Card>
                <Card title="Failed jobs" description="Jobs that crashed. Deliveries refused by a platform are under Failed events." flush>
                    {s.failed_jobs.length ? (
                        <div className="overflow-x-auto"><table className="table">
                            <thead><tr><th>Job</th><th>Error</th><th>Failed</th><th><span className="sr-only">Actions</span></th></tr></thead>
                            <tbody>{s.failed_jobs.map((j) => (
                                <tr key={j.uuid}><td className="font-medium">{j.name}<span className="block text-xs font-normal text-muted">{j.connection} · {j.queue}</span></td><td className="max-w-lg break-words">{j.error}</td><td className="whitespace-nowrap text-muted">{dateTime(j.failed_at)}</td>
                                    <td><span className="flex gap-2"><Button manage small onClick={() => router.post(`/queue/failed/${j.uuid}/retry`, {}, { preserveScroll: true })}>Retry</Button><Button manage small variant="ghost" onClick={() => router.delete(`/queue/failed/${j.uuid}`, { preserveScroll: true })}>Remove</Button></span></td></tr>
                            ))}</tbody>
                        </table></div>
                    ) : <EmptyState icon="check" title="No failed jobs" />}
                </Card>
            </div>
        </>
    );
}
