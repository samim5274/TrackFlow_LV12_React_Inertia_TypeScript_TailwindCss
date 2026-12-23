import React from 'react';
import { Head } from '@inertiajs/react';

type Props = {
  stats: { businesses: number; events_today: number; delivered: number; failed: number };
  recentEvents: Array<{ id: number; event_name: string; event_id: string; status: string; created_at: string; website?: { name: string; domain: string } }>;
};

const Metric = ({ label, value }: { label: string; value: number }) => (
  <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <p className="text-sm text-slate-500 dark:text-slate-400">{label}</p>
    <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">{value.toLocaleString()}</p>
  </div>
);

export default function Dashboard({ stats, recentEvents }: Props) {
  return (
    <>
      <Head title="TrackFlow Dashboard" />
      <main className="min-h-screen bg-slate-50 px-4 py-8 text-slate-900 dark:bg-slate-950 dark:text-white sm:px-8">
        <div className="mx-auto max-w-7xl">
          <header className="mb-8 flex flex-wrap items-center justify-between gap-3">
            <div><p className="text-sm font-medium text-teal-600">TRACKFLOW</p><h1 className="text-2xl font-bold">Tracking Overview</h1></div>
            <span className="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">Public read-only dashboard</span>
          </header>
          <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Metric label="Active businesses" value={stats.businesses} />
            <Metric label="Events today" value={stats.events_today} />
            <Metric label="Delivered today" value={stats.delivered} />
            <Metric label="Failed today" value={stats.failed} />
          </section>
          <section className="mt-8 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div className="border-b border-slate-200 p-5 dark:border-slate-800"><h2 className="font-semibold">Recent events</h2></div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800"><tr><th className="px-5 py-3">Event</th><th className="px-5 py-3">Website</th><th className="px-5 py-3">Status</th><th className="px-5 py-3">Received</th></tr></thead>
                <tbody>{recentEvents.map((event) => <tr key={event.id} className="border-t border-slate-100 dark:border-slate-800">
                  <td className="px-5 py-4"><div className="font-medium">{event.event_name}</div><div className="text-xs text-slate-500">{event.event_id}</div></td>
                  <td className="px-5 py-4">{event.website?.name ?? '—'}<div className="text-xs text-slate-500">{event.website?.domain}</div></td>
                  <td className="px-5 py-4"><span className="rounded-full bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">{event.status}</span></td>
                  <td className="px-5 py-4 text-slate-500">{new Date(event.created_at).toLocaleString()}</td>
                </tr>)}</tbody>
              </table>
              {recentEvents.length === 0 && <p className="p-8 text-center text-sm text-slate-500">No events received yet.</p>}
            </div>
          </section>
        </div>
      </main>
    </>
  );
}
