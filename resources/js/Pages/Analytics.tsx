import { Head } from '@inertiajs/react';
import { ReportFilterBar } from '@/components/filters';
import { ByLabel, ByPlatform, ConversionTrend, EventsOverTime, Kpis, Outcome, share } from '@/components/report';
import { Card, PageHeader, PlatformTag } from '@/components/ui';
import { number } from '@/lib';
import { iso } from '@/today';
import type { Report, ReportFilters } from '@/types';

export default function Analytics({ filters, report, eventNames }: { filters: ReportFilters; report: Report; eventNames: string[] }) {
    return (
        <>
            <Head title="Analytics" />
            <PageHeader title="Analytics" description="Totals are kept after raw events are deleted. Test events are not counted." />
            <ReportFilterBar url="/analytics" filters={filters} today={iso(report.timezone)} eventNames={eventNames}>
                {() => (
                    <div className="space-y-5">
                        <Kpis report={report} />
                        <div className="grid gap-5 lg:grid-cols-2"><EventsOverTime report={report} className="min-w-0" /><ConversionTrend report={report} /></div>
                        <div className="grid gap-5 lg:grid-cols-2"><ByPlatform report={report} /><Outcome report={report} /></div>
                        <div className="grid gap-5 lg:grid-cols-2">
                            <ByLabel title="Events by website" head="Website" rows={report.by_website} />
                            <ByLabel title="Event types" head="Event" rows={report.by_event} />
                        </div>
                        {report.by_platform.length > 0 && (
                            <Card title="Platform performance" flush>
                                <div className="overflow-x-auto">
                                    <table className="table">
                                        <thead><tr><th>Platform</th><th className="num">Deliveries</th><th className="num">Delivered</th><th className="num">Failed</th><th className="num">Pending</th><th className="num">Skipped</th><th className="num">Conversions</th><th className="num">Share delivered</th></tr></thead>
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
