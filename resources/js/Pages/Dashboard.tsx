import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { EventDrawer, EventTable } from '@/components/events';
import { ReportFilterBar } from '@/components/filters';
import { Icon } from '@/components/icons';
import { ByLabel, ByPlatform, EventsOverTime, Kpis, Outcome } from '@/components/report';
import { Card, EmptyState, PageHeader } from '@/components/ui';
import { iso } from '@/today';
import type { EventRow, Report, ReportFilters } from '@/types';
import { tr } from '@/i18n';

type Props = { filters: ReportFilters; report: Report; recentEvents: EventRow[]; setup: { websites: number; integrations: number; events: boolean }; eventNames: string[] };

export default function Dashboard({ filters, report, recentEvents, setup, eventNames }: Props) {
    const [open, setOpen] = useState<string | null>(null);
    const steps = [
        { done: setup.websites > 0, label: tr('Add a website'), href: '/websites' },
        { done: setup.integrations > 0, label: tr('Connect a platform'), href: '/integrations' },
        { done: setup.events, label: tr('Install the snippet and receive an event'), href: '/websites' },
    ];
    return (
        <>
            <Head title={tr('Overview')} />
            <PageHeader title={tr('Overview')} />
            {steps.some((s) => !s.done) && (
                <section className="card mb-6 p-5">
                    <h2 className="text-sm font-semibold">{tr('Finish setting up')}</h2>
                    <ol className="mt-3 flex flex-wrap gap-x-8 gap-y-2 text-sm">
                        {steps.map((s) => (
                            <li key={s.label} className="flex items-center gap-2">
                                <span className={`grid size-5 place-items-center rounded-full ${s.done ? 'bg-good-soft text-good' : 'border border-line-strong'}`}>{s.done && <Icon name="check" className="size-3" />}</span>
                                {s.done ? <span className="text-muted">{s.label}<span className="sr-only">{' '}{tr('(done)')}</span></span> : <Link href={s.href} className="font-medium text-brand hover:underline">{s.label}</Link>}
                            </li>
                        ))}
                    </ol>
                </section>
            )}
            <ReportFilterBar url="/" filters={filters} today={iso(report.timezone)} eventNames={eventNames}>
                {() => (
                    <div className="space-y-5">
                        <Kpis report={report} />
                        <div className="grid gap-5 lg:grid-cols-3">
                            <EventsOverTime report={report} className="min-w-0 lg:col-span-2" />
                            <Outcome report={report} />
                        </div>
                        <div className="grid gap-5 lg:grid-cols-3">
                            <ByPlatform report={report} />
                            <ByLabel title={tr('Events by website')} head={tr('Website')} rows={report.by_website} />
                            <ByLabel title={tr('Event types')} head={tr('Event')} rows={report.by_event} />
                        </div>
                        <Card title={tr('Recent events')} flush actions={<Link href="/logs" className="text-sm font-medium text-brand hover:underline">{tr('All events')}</Link>}>
                            {recentEvents.length ? <EventTable events={recentEvents} onOpen={setOpen} /> : <EmptyState icon="bolt" title={tr('No events yet')}>{tr('Events appear here within seconds of being received.')}</EmptyState>}
                        </Card>
                    </div>
                )}
            </ReportFilterBar>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
        </>
    );
}
