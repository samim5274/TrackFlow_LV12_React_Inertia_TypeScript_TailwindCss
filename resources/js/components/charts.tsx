import { useId, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { compact, day, number } from '@/lib';
import { Button, Card, EmptyState } from './ui';
import { tr } from '@/i18n';

type Series = { key: string; label: string; color: string };
type Row = { label: string; value: number; detail?: string; color?: string; node?: ReactNode };

/** Card with a switch between the chart and the same numbers as a table. */
export function ChartCard({ title, description, empty, table, children }: { title: string; description?: string; empty: boolean; table: { head: string[]; rows: (string | number)[][] }; children: ReactNode }) {
    const [asTable, setAsTable] = useState(false);
    return (
        <Card title={title} description={description} actions={!empty && <Button variant="ghost" small className="-mt-1 -mr-2.5" aria-pressed={asTable} onClick={() => setAsTable(!asTable)}>{asTable ? tr('Show chart') : tr('Show table')}</Button>}>
            {empty ? <EmptyState icon="chart" title={tr('No events in this range')}>{tr('Try a longer range or remove a filter.')}</EmptyState> : asTable ? (
                <div className="-mx-5 max-h-72 overflow-auto">
                    <table className="table">
                        <thead><tr>{table.head.map((h, i) => <th key={h} className={i ? 'num' : ''}>{h}</th>)}</tr></thead>
                        <tbody>{table.rows.map((row, r) => <tr key={r}>{row.map((cell, i) => <td key={i} className={i ? 'num' : ''}>{typeof cell === 'number' ? number(cell) : cell}</td>)}</tr>)}</tbody>
                    </table>
                </div>
            ) : children}
        </Card>
    );
}

function ticks(max: number): number[] {
    if (max <= 4) return Array.from({ length: Math.max(1, max) + 1 }, (_, i) => i);
    const raw = max / 4;
    const magnitude = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => s >= raw && Number.isInteger(s)) ?? magnitude * 10;
    return Array.from({ length: Math.ceil(max / step) + 1 }, (_, i) => i * step);
}

export function LineChart({ data, series, label }: { data: ({ date: string } & Record<string, number | string>)[]; series: Series[]; label: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(600);
    const [active, setActive] = useState<number | null>(null);
    useLayoutEffect(() => {
        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        if (box.current) {
            // Before the first paint, so a narrow card never shows the default width.
            setWidth(box.current.clientWidth);
            observer.observe(box.current);
        }
        return () => observer.disconnect();
    }, []);

    const value = (i: number, key: string) => Number(data[i][key] ?? 0);
    const scale = ticks(Math.ceil(Math.max(1, ...data.flatMap((_, i) => series.map((s) => value(i, s.key))))));
    const top = scale[scale.length - 1];
    const height = 220;
    const pad = { l: 12 + compact(top).length * 7, r: 12, t: 10, b: 26 };
    const inner = Math.max(1, width - pad.l - pad.r);
    const x = (i: number) => pad.l + (data.length === 1 ? inner / 2 : (i / (data.length - 1)) * inner);
    const y = (v: number) => pad.t + (1 - v / top) * (height - pad.t - pad.b);
    const every = Math.max(1, Math.ceil(data.length / Math.max(2, Math.floor(inner / 72))));

    const move = (e: PointerEvent) => {
        const left = e.clientX - (box.current?.getBoundingClientRect().left ?? 0) - pad.l;
        setActive(Math.min(data.length - 1, Math.max(0, Math.round((left / inner) * (data.length - 1)))));
    };
    const key = (e: KeyboardEvent) => {
        const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
        if (step) {
            e.preventDefault();
            setActive(Math.min(data.length - 1, Math.max(0, (active ?? data.length - 1) + step)));
        }
    };

    return (
        <div>
            {series.length > 1 && (
                <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                    {series.map((s) => <li key={s.key} className="flex items-center gap-1.5"><span className="h-0.5 w-3.5 rounded" style={{ background: s.color }} />{s.label}</li>)}
                </ul>
            )}
            <div ref={box} className="relative" style={{ height }}>
                <svg width={width} height={height} role="img" aria-label={tr('{0}. Use the arrow keys to read values.', label)} tabIndex={0} className="block touch-pan-y"
                    onPointerMove={move} onPointerLeave={() => setActive(null)} onKeyDown={key} onFocus={() => setActive(data.length - 1)} onBlur={() => setActive(null)}>
                    {scale.map((t) => (
                        <g key={t}>
                            <line x1={pad.l} x2={width - pad.r} y1={y(t)} y2={y(t)} stroke={t ? 'var(--grid)' : 'var(--line-strong)'} />
                            <text x={pad.l - 8} y={y(t) + 4} textAnchor="end" fontSize="11" fill="var(--muted)" className="tabular-nums">{compact(t)}</text>
                        </g>
                    ))}
                    {data.map((d, i) => (data.length - 1 - i) % every === 0 && (
                        <text key={d.date} x={x(i)} y={height - 6} fontSize="11" fill="var(--muted)" textAnchor={data.length > 1 && i === data.length - 1 ? 'end' : i === 0 && data.length > 1 ? 'start' : 'middle'}>{day(d.date)}</text>
                    ))}
                    {active !== null && <line x1={x(active)} x2={x(active)} y1={pad.t} y2={height - pad.b} stroke="var(--line-strong)" />}
                    {series.map((s) => {
                        const points = data.map((_, i) => `${x(i)},${y(value(i, s.key))}`);
                        return (
                            <g key={s.key}>
                                {series.length === 1 && data.length > 1 && <path d={`M${points.join('L')}L${x(data.length - 1)},${y(0)}L${x(0)},${y(0)}Z`} fill={s.color} opacity="0.1" />}
                                {data.length > 1 && <path d={`M${points.join('L')}`} fill="none" stroke={s.color} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />}
                                {(active !== null || data.length === 1) && <circle cx={x(active ?? 0)} cy={y(value(active ?? 0, s.key))} r="4.5" fill={s.color} stroke="var(--surface)" strokeWidth="2" />}
                            </g>
                        );
                    })}
                </svg>
                {active !== null && (
                    <div role="status" className="pointer-events-none absolute top-1 z-10 rounded-lg border bg-surface px-3 py-2 text-xs shadow-md"
                        style={x(active) > width / 2 ? { right: width - x(active) + 10 } : { left: x(active) + 10 }}>
                        <p className="mb-1 text-muted">{day(data[active].date)}</p>
                        {series.map((s) => (
                            <p key={s.key} className="flex items-center gap-2 whitespace-nowrap">
                                <span className="h-0.5 w-3 rounded" style={{ background: s.color }} />
                                <strong className="font-semibold tabular-nums">{number(value(active, s.key))}</strong>
                                <span className="text-muted">{s.label}</span>
                            </p>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}

/** Ranked horizontal bars. One hue unless a row brings its own identity color. */
export function BarList({ rows }: { rows: Row[] }) {
    const max = Math.max(1, ...rows.map((r) => r.value));
    return (
        <ul className="space-y-3">
            {rows.map((row) => (
                <li key={row.label} className="group" title={`${row.label}: ${number(row.value)}${row.detail ? ` · ${row.detail}` : ''}`}>
                    <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
                        <span className="min-w-0 truncate">{row.label}{row.detail && <span className="text-muted"> · {row.detail}</span>}</span>
                        <span className="font-medium tabular-nums">{number(row.value)}</span>
                    </div>
                    <div className="h-2.5">
                        <div className="h-full rounded-r-[4px] transition-[filter] group-hover:brightness-110" style={{ width: `${(row.value / max) * 100}%`, minWidth: row.value ? 3 : 0, background: row.color ?? 'var(--series-1)' }} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** Parts of one whole. Legend carries the names and values. */
export function SegmentedBar({ parts, label }: { parts: Row[]; label: string }) {
    const id = useId();
    const total = parts.reduce((sum, p) => sum + p.value, 0);
    const share = (v: number) => (total ? `${((v / total) * 100).toFixed(v && v / total < 0.01 ? 1 : 0)}%` : '0%');
    return (
        <div>
            <div role="img" aria-labelledby={id} className="flex h-2 gap-0.5 overflow-hidden rounded-full">
                {parts.filter((p) => p.value > 0).map((p) => <div key={p.label} title={`${p.label}: ${number(p.value)} (${share(p.value)})`} style={{ flexGrow: p.value, flexBasis: 0, minWidth: 4, background: p.color }} />)}
            </div>
            <span id={id} className="sr-only">{label}: {parts.map((p) => `${p.label} ${number(p.value)}`).join(', ')}</span>
            <ul className="mt-5 space-y-2.5 text-sm">
                {parts.map((p) => (
                    <li key={p.label} className="flex items-center justify-between gap-3">
                        <span className="flex items-center gap-2">{p.node}<span>{p.label}</span></span>
                        <span className="tabular-nums"><strong className="font-medium">{number(p.value)}</strong> <span className="ml-1 inline-block w-11 text-right text-muted">{share(p.value)}</span></span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
