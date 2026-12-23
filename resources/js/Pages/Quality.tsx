import { Head } from '@inertiajs/react';
import { useFilters, WebsiteSelect } from '@/components/filters';
import { Badge, EmptyState, Notice, PageHeader } from '@/components/ui';
import { number } from '@/lib';
import { tr } from '@/i18n';

type Row = { website: string; website_id: number; event: string; total: number; duplicates: number; duplicate_rate: number; server_rate: number; match: Record<string, number>; healthcare: boolean; issues: [string, number][] };
const KEYS: Record<string, string> = { em: tr('Email'), ph: tr('Phone'), external_id: tr('Customer ID'), fbp: 'fbp', fbc: 'fbc', gclid: 'gclid', ttclid: 'ttclid', sc_click_id: 'ScCid', client_ip_address: tr('IP address'), client_user_agent: tr('User agent') };
const ISSUES: Record<string, (rate: number) => string> = {
    missing_url: (n) => tr('{0}% have no page URL. Meta and TikTok need it for website events.', n),
    missing_value: (n) => tr('{0}% have no value, so revenue cannot be reported.', n),
    missing_currency: (n) => tr('{0}% have no currency. Platforms may ignore the value.', n),
    missing_user_agent: (n) => tr('{0}% have no user agent. Meta refuses these. Send client_user_agent from your server.', n),
    few_contacts: (n) => tr('Only {0}% carry an email or phone. Sending one from your server improves matching.', n),
    browser_only: () => tr('Sent by the browser only. Ad blockers can hide some. Confirm it from your server with the same event_id.'),
};

export default function Quality({ filters, days, rows }: { filters: { website_id: number | null }; days: number; rows: Row[] }) {
    const { apply, loading } = useFilters('/quality', filters);
    return (
        <>
            <Head title={tr('Event quality')} />
            <PageHeader title={tr('Event quality')} description={tr("How complete the events of the last {0} days are. Only counts are shown, never anyone's data.", days)} />
            <div className="mb-4"><WebsiteSelect value={filters.website_id} onChange={(v) => apply({ website_id: v ? Number(v) : null })} /></div>
            <div className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : ''}`}>
                {rows.some((r) => r.healthcare) && <Notice>{tr('Websites in healthcare privacy mode send no identities on purpose, so their match coverage stays low.')}</Notice>}
                <div className="card overflow-x-auto">
                    {rows.length ? <table className="table">
                        <thead><tr><th>{tr('Event')}</th><th className="num">{tr('Events')}</th><th className="num">{tr('From server')}</th><th className="num">{tr('Duplicates')}</th><th>{tr('What to improve')}</th></tr></thead>
                        <tbody>{rows.map((r) => (
                            <tr key={`${r.website_id}${r.event}`}>
                                <td><span className="font-medium">{r.event}</span><span className="block text-xs text-muted">{r.website}</span></td>
                                <td className="num">{number(r.total)}</td><td className="num">{r.server_rate}%</td>
                                <td className="num">{r.duplicate_rate}%<span className="block text-xs text-muted">{number(r.duplicates)}</span></td>
                                <td className="min-w-72">{r.issues.length ? <ul className="space-y-1">{r.issues.map(([code, n]) => <li key={code}>{ISSUES[code](n)}</li>)}</ul> : <Badge tone="good" icon="check">{tr('Complete')}</Badge>}</td>
                            </tr>
                        ))}</tbody>
                    </table> : <EmptyState icon="check" title={tr('No events in this period')}>{tr('Install the snippet on a website first.')}</EmptyState>}
                </div>
                {rows.length > 0 && <div className="card overflow-x-auto">
                    <div className="px-5 pt-4 pb-2"><h2 className="text-sm font-semibold">{tr('Match keys')}</h2><p className="text-sm text-muted">{tr('Share of events that carry each key. Platforms use them to connect an event to an ad.')}</p></div>
                    <table className="table"><thead><tr><th>{tr('Event')}</th>{Object.values(KEYS).map((k) => <th key={k} className="num">{k}</th>)}</tr></thead>
                        <tbody>{rows.map((r) => <tr key={`${r.website_id}${r.event}`}><td><span className="font-medium">{r.event}</span><span className="block text-xs text-muted">{r.website}</span></td>{Object.keys(KEYS).map((k) => <td key={k} className={`num ${r.match[k] ? '' : 'text-muted'}`}>{r.match[k]}%</td>)}</tr>)}</tbody></table>
                </div>}
                <p className="text-sm text-muted">{tr('Duplicates are second copies of an event that was already stored, for example from the browser and then the server. They are counted, not sent twice.')}</p>
            </div>
        </>
    );
}
