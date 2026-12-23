import { compact, day, number, platformName, PLATFORMS } from '@/lib';
import type { Report } from '@/types';
import { BarList, ChartCard, LineChart, SegmentedBar } from './charts';
import { Icon, type IconName } from './icons';
import { tr } from '@/i18n';

export function Tile({ label, value, delta, goodWhenUp = true, hint }: { label: string; value: string; delta?: { now: number; before: number }; goodWhenUp?: boolean; hint?: string }) {
    const change = delta && delta.before > 0 ? ((delta.now - delta.before) / delta.before) * 100 : null;
    const tone = change === null || Math.abs(change) < 0.5 ? 'text-muted' : change > 0 === goodWhenUp ? 'text-good' : 'text-bad';
    return (
        <div className="bg-surface p-4" title={hint}>
            <p className="text-[0.8125rem] text-muted">{label}</p>
            <p className="mt-1 text-2xl font-semibold tracking-tight">{value}</p>
            <p className={`mt-0.5 min-h-4 text-xs ${tone}`}>{change !== null && tr('{0}{1}% vs previous period', change > 0 ? '+' : '', change.toFixed(0))}</p>
        </div>
    );
}

export function Kpis({ report }: { report: Report }) {
    const { kpis: k, previous: p } = report;
    return (
        <section aria-label={tr('Key figures')} className="card grid grid-cols-2 gap-px overflow-hidden bg-line md:grid-cols-4">
            <Tile label={tr('Total events')} value={compact(k.total)} delta={{ now: k.total, before: p.total }} />
            <Tile label={tr('Unique conversions')} value={compact(k.conversions)} delta={{ now: k.conversions, before: p.conversions }} hint={tr('Purchase, Lead, registration, contact and similar events, counted once per event ID')} />
            <Tile label={tr('Successful')} value={compact(k.delivered)} delta={{ now: k.delivered, before: p.delivered }} hint={tr('Delivered to every destination')} />
            <Tile label={tr('Failed')} value={compact(k.failed)} delta={{ now: k.failed, before: p.failed }} goodWhenUp={false} hint={tr('Failed for at least one destination')} />
            <Tile label={tr('Browser events')} value={compact(k.browser)} />
            <Tile label={tr('Server events')} value={compact(k.server)} />
            <Tile label={tr('Pending')} value={compact(k.pending)} />
            <Tile label={tr('Platform delivery rate')} value={k.delivery_rate === null ? '—' : `${k.delivery_rate}%`} hint={tr('Delivered ÷ (delivered + failed) across platforms')} />
        </section>
    );
}

export function EventsOverTime({ report, className }: { report: Report; className?: string }) {
    return (
        <div className={className}>
            <ChartCard title={tr('Events over time')} description={tr('Per day, {0}', report.timezone)} empty={report.kpis.total === 0}
                table={{ head: [tr('Day'), tr('Received'), tr('Delivered'), tr('Failed')], rows: report.over_time.map((d) => [day(d.date), d.total, d.delivered, d.failed]) }}>
                <LineChart label={tr('Events per day')} data={report.over_time} series={[
                    { key: 'total', label: tr('Received'), color: 'var(--series-1)' },
                    { key: 'delivered', label: tr('Delivered'), color: 'var(--series-3)' },
                    { key: 'failed', label: tr('Failed'), color: 'var(--series-2)' },
                ]} />
            </ChartCard>
        </div>
    );
}

export function ConversionTrend({ report }: { report: Report }) {
    return (
        <ChartCard title={tr('Conversions')} description={tr('Unique conversions per day')} empty={report.kpis.conversions === 0}
            table={{ head: [tr('Day'), tr('Conversions')], rows: report.over_time.map((d) => [day(d.date), d.conversions]) }}>
            <LineChart label={tr('Conversions per day')} data={report.over_time} series={[{ key: 'conversions', label: tr('Conversions'), color: 'var(--series-1)' }]} />
        </ChartCard>
    );
}

export function Outcome({ report }: { report: Report }) {
    const k = report.kpis;
    const mark = (icon: IconName, color: string) => <span className="grid size-4 place-items-center rounded-full" style={{ background: color, color: color === 'var(--status-warning)' ? '#0b0b0b' : '#fff' }}><Icon name={icon} className="size-2.5" /></span>;
    const parts = [
        { label: tr('Delivered'), value: k.delivered, color: 'var(--status-good)', node: mark('check', 'var(--status-good)') },
        { label: tr('Failed'), value: k.failed, color: 'var(--status-critical)', node: mark('close', 'var(--status-critical)') },
        { label: tr('Pending'), value: k.pending, color: 'var(--status-warning)', node: mark('clock', 'var(--status-warning)') },
        { label: tr('No destination'), value: k.skipped, color: 'var(--status-neutral)', node: mark('minus', 'var(--status-neutral)') },
    ];
    return (
        <ChartCard title={tr('Outcome')} description={tr('What happened to received events')} empty={k.total === 0} table={{ head: [tr('Outcome'), tr('Events')], rows: parts.map((p) => [p.label, p.value]) }}>
            <SegmentedBar parts={parts} label={tr('Event outcome')} />
        </ChartCard>
    );
}

export function ByPlatform({ report }: { report: Report }) {
    const rows = report.by_platform;
    return (
        <ChartCard title={tr('Deliveries by platform')} description={tr('One event can go to several platforms')} empty={rows.length === 0}
            table={{ head: [tr('Platform'), tr('Deliveries'), tr('Delivered'), tr('Failed'), tr('Skipped'), tr('Rate')], rows: rows.map((r) => [platformName(r.platform), r.total, r.delivered, r.failed, r.skipped, r.rate === null ? '—' : `${r.rate}%`]) }}>
            <BarList rows={rows.map((r) => ({ label: platformName(r.platform), value: r.total, detail: r.rate === null ? undefined : tr('{0}% delivered', r.rate), color: PLATFORMS[r.platform]?.color }))} />
        </ChartCard>
    );
}

export function ByLabel({ title, head, rows }: { title: string; head: string; rows: Report['by_event'] }) {
    return (
        <ChartCard title={title} empty={rows.length === 0} table={{ head: [head, tr('Events'), tr('Delivered'), tr('Failed'), tr('Conversions')], rows: rows.map((r) => [r.label, r.total, r.delivered, r.failed, r.conversions]) }}>
            <BarList rows={rows.map((r) => ({ label: r.label, value: r.total }))} />
        </ChartCard>
    );
}

export const share = (part: number, whole: number) => (whole ? `${number(Math.round((part / whole) * 100))}%` : '—');
