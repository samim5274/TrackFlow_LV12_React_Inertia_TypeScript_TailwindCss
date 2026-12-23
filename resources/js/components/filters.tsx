import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { clean, PLATFORMS } from '@/lib';
import type { ReportFilters } from '@/types';
import { Icon } from './icons';
import { tr } from '@/i18n';

export function FilterSelect({ label, value, onChange, options, all }: { label: string; value: string | number | null; onChange: (value: string) => void; options: { value: string | number; label: string }[]; all?: string }) {
    return (
        <select aria-label={label} value={value ?? ''} onChange={(e) => onChange(e.target.value)} className="input min-w-0 flex-[1_1_40%] sm:w-auto sm:max-w-52 sm:flex-none">
            {all !== undefined && <option value="">{all}</option>}
            {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        </select>
    );
}

export function WebsiteSelect({ value, onChange }: { value: string | number | null; onChange: (value: string) => void }) {
    const { websites } = usePage().props.app;
    return <FilterSelect label={tr('Website')} all={tr('All websites')} value={value} onChange={onChange} options={websites.map((w) => ({ value: w.id, label: w.name }))} />;
}

export function PlatformSelect({ value, onChange }: { value: string | null; onChange: (value: string) => void }) {
    return <FilterSelect label={tr('Platform')} all={tr('All platforms')} value={value} onChange={onChange} options={Object.entries(PLATFORMS).map(([key, p]) => ({ value: key, label: p.name }))} />;
}

/** Waits for a pause in typing before it searches. */
export function SearchBox({ value, onSearch, placeholder }: { value: string; onSearch: (value: string) => void; placeholder: string }) {
    const [text, setText] = useState(value);
    const timer = useRef<number>(undefined);
    useEffect(() => () => window.clearTimeout(timer.current), []);
    return (
        <input type="search" aria-label={placeholder} placeholder={placeholder} value={text} className="input w-full sm:w-64"
            onChange={(e) => {
                const next = e.target.value;
                setText(next);
                window.clearTimeout(timer.current);
                timer.current = window.setTimeout(() => onSearch(next), 350);
            }} />
    );
}

/** Reloads the page with new filters and keeps the old content visible, dimmed. */
export function useFilters<T extends object>(url: string, filters: T) {
    const [loading, setLoading] = useState(false);
    const apply = (change: Partial<T>) => router.get(url, clean({ ...filters, ...change }), {
        preserveState: true, preserveScroll: true, replace: true,
        onStart: () => setLoading(true), onFinish: () => setLoading(false),
    });
    return { apply, loading };
}

const iso = (date: Date) => date.toISOString().slice(0, 10);
const shift = (date: string, days: number) => iso(new Date(new Date(date + 'T00:00:00Z').getTime() + days * 86400000));

export function DateRange({ from, to, today, onChange }: { from: string; to: string; today: string; onChange: (range: { from: string; to: string }) => void }) {
    const presets = [['1', tr('Today'), 0], ['7', tr('Last 7 days'), 6], ['30', tr('Last 30 days'), 29], ['90', tr('Last 90 days'), 89]] as const;
    const current = to === today ? presets.find(([, , back]) => shift(today, -back) === from)?.[0] : undefined;
    const [custom, setCustom] = useState(!current);
    const [range, setRange] = useState({ from, to });
    const valid = range.from && range.to && range.from <= range.to;
    return (
        <>
            <FilterSelect label={tr('Date range')} value={custom ? 'custom' : current ?? 'custom'} options={[...presets.map(([value, label]) => ({ value, label })), { value: 'custom', label: tr('Custom range') }]}
                onChange={(value) => {
                    const preset = presets.find(([key]) => key === value);
                    setCustom(!preset);
                    if (preset) onChange({ from: shift(today, -preset[2]), to: today });
                    else setRange({ from, to });
                }} />
            {custom && (
                <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => { e.preventDefault(); if (valid) onChange(range); }}>
                    <input type="date" aria-label={tr('From')} max={today} value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className="input w-auto" />
                    <span className="text-sm text-muted">{tr('to')}</span>
                    <input type="date" aria-label={tr('To')} max={today} value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className="input w-auto" />
                    <button className="btn btn-secondary" disabled={!valid}>{tr('Apply')}</button>
                </form>
            )}
        </>
    );
}

export function ReportFilterBar({ url, filters, today, eventNames, children }: { url: string; filters: ReportFilters; today: string; eventNames: string[]; children: (loading: boolean) => ReactNode }) {
    const { apply, loading } = useFilters(url, filters);
    return (
        <>
            <div className="mb-5 flex flex-wrap items-center gap-2">
                <DateRange from={filters.from} to={filters.to} today={today} onChange={apply} />
                <WebsiteSelect value={filters.website_id} onChange={(v) => apply({ website_id: v ? Number(v) : null })} />
                <PlatformSelect value={filters.platform} onChange={(v) => apply({ platform: v || null })} />
                <FilterSelect label={tr('Event')} all={tr('All events')} value={filters.event_name} onChange={(v) => apply({ event_name: v || null })}
                    options={[...new Set([...eventNames, ...(filters.event_name ? [filters.event_name] : [])])].map((n) => ({ value: n, label: n }))} />
                {loading && <Icon name="refresh" className="size-4 animate-spin text-muted" />}
            </div>
            <div className={`transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>{children(loading)}</div>
        </>
    );
}
