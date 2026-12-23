import { Head } from '@inertiajs/react';
import { ReportFilterBar } from '@/components/filters';
import { ByLabel, ByPlatform, ConversionTrend, EventsOverTime, Kpis, Outcome, share } from '@/components/report';
import { Card, PageHeader, PlatformTag } from '@/components/ui';
import { number } from '@/lib';
import { iso } from '@/today';
import type { Report, ReportFilters } from '@/types';
import { tr } from '@/i18n';

export default function Analytics({ filters, report, eventNames }: { filters: ReportFilters; report: Report; eventNames: string[] }) {
    return (
        <>
            <Head title={tr('Analytics')} />
            <PageHeader title={tr('Analytics')} description={tr('Totals are kept after raw events are deleted. Test events are not counted.')} />
            <ReportFilterBar url="/analytics" filters={filters} today={iso(report.timezone)} eventNames={eventNames}>
                {() => (
                    <div className="space-y-5">
                        <Kpis report={report} />
                        <div className="grid gap-5 lg:grid-cols-2"><EventsOverTime report={report} className="min-w-0" /><ConversionTrend report={report} /></div>
                        <div className="grid gap-5 lg:grid-cols-2"><ByPlatform report={report} /><Outcome report={report} /></div>
                        <div className="grid gap-5 lg:grid-cols-2">
                            <ByLabel title={tr('Events by website')} head={tr('Website')} rows={report.by_website} />
                            <ByLabel title={tr('Event types')} head={tr('Event')} rows={report.by_event} />
                        </div>
                        {report.by_platform.length > 0 && (
                            <Card title={tr('Platform performance')} flush>
                                <div className="overflow-x-auto">
                                    <table className="table">
                                        <thead><tr><th>{tr('Platform')}</th><th className="num">{tr('Deliveries')}</th><th className="num">{tr('Delivered')}</th><th className="num">{tr('Failed')}</th><th className="num">{tr('Pending')}</th><th className="num">{tr('Skipped')}</th><th className="num">{tr('Conversions')}</th><th className="num">{tr('Share delivered')}</th></tr></thead>
                                        <tbody>{report.by_platform.map((p) => (
                                            <tr key={p.platform}><td><PlatformTag platform={p.platform} /></td><td className="num">{number(p.total)}</td><td className="num">{number(p.delivered)}</td><td className="num">{number(p.failed)}</td><td className="num">{number(p.pending)}</td><td className="num">{number(p.skipped)}</td><td className="num">{number(p.conversions)}</td><td className="num">{share(p.delivered, p.total)}</td></tr>
                                        ))}</tbody>
                                    </table>
                                </div>
                            </Card>
                        )}
                    </div>
                )}
            </ReportFilterBar>
        </>
    );
}
