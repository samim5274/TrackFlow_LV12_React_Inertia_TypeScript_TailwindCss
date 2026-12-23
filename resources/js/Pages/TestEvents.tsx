import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useState } from 'react';
import { EventBody, EventDrawer, EventTable } from '@/components/events';
import { Button, Card, EmptyState, ErrorState, Field, JsonView, Notice, PageHeader, Skeleton } from '@/components/ui';
import { errorMessage, platformName } from '@/lib';
import type { EventDetail, EventRow, Json } from '@/types';
import { tr, tx } from '@/i18n';

type Site = { id: number; name: string; url: string; currency: string; pixels: { id: number; name: string; external_id: string; platform: string; ready: boolean }[] };
type Preview = { ready: boolean; reason: string | null; payload: Json | null };

export default function TestEvents({ websites, eventNames, recent }: { websites: Site[]; eventNames: string[]; recent: EventRow[] }) {
    const first = websites.find((w) => w.pixels.length) ?? websites[0];
    const [form, setForm] = useState({ website_id: first?.id ?? 0, pixel_id: first?.pixels[0]?.id ?? 0, event_name: 'Purchase', value: '100', email: 'test@example.com', gclid: '' });
    const [state, setState] = useState<{ busy?: 'preview' | 'send'; error?: string; preview?: Preview; result?: EventDetail }>({});
    const [open, setOpen] = useState<string | null>(null);
    const site = websites.find((w) => w.id === form.website_id);
    const pixel = site?.pixels.find((p) => p.id === form.pixel_id);
    const set = (change: Partial<typeof form>) => { setForm({ ...form, ...change }); setState({}); };
    const run = async (kind: 'preview' | 'send') => {
        setState({ busy: kind });
        const body = { ...form, value: form.value || null, email: form.email || null, gclid: form.gclid || null, currency: site?.currency };
        try {
            if (kind === 'preview') setState({ preview: (await axios.post<Preview>('/test-events/preview', body)).data });
            else {
                setState({ result: (await axios.post<EventDetail>('/test-events', body)).data });
                router.reload({ only: ['recent'] });
            }
        } catch (e) {
            setState({ error: errorMessage(e) });
        }
    };
    return (
        <>
            <Head title={tr('Test events')} />
            <PageHeader title={tr('Test events')} description={tr("Send one labelled event to one pixel and read the platform's answer. Test events are left out of analytics.")} />
            <div className="grid gap-5 lg:grid-cols-2">
                <Card title={tr('Event')}>
                    {!first?.pixels.length ? <EmptyState icon="flask" title={tr('Nothing to test yet')} action={<Link href="/pixels" className="btn btn-primary">{tr('Assign a pixel')}</Link>}>{tr('Assign a pixel to a website first.')}</EmptyState> : (
                        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); void run('send'); }}>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label={tr('Website')}><select className="input" value={form.website_id} onChange={(e) => { const id = Number(e.target.value); set({ website_id: id, pixel_id: websites.find((w) => w.id === id)?.pixels[0]?.id ?? 0 }); }}>{websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
                                <Field label={tr('Pixel')}><select className="input" value={form.pixel_id} onChange={(e) => set({ pixel_id: Number(e.target.value) })}>{site?.pixels.length ? site.pixels.map((p) => <option key={p.id} value={p.id}>{platformName(p.platform)}: {p.name}</option>) : <option value={0}>{tr('No pixel assigned')}</option>}</select></Field>
                                <Field label={tr('Event')}><select className="input" value={form.event_name} onChange={(e) => set({ event_name: e.target.value })}>{eventNames.map((n) => <option key={n}>{n}</option>)}</select></Field>
                                <Field label={tr('Value ({0})', site?.currency ?? '')} optional={form.event_name !== 'Purchase'}><input className="input" type="number" min={0} step="0.01" required={form.event_name === 'Purchase'} value={form.value} onChange={(e) => set({ value: e.target.value })} /></Field>
                                <Field label={tr('Email')} optional help={tr('Hashed before it is sent.')}><input className="input" type="email" value={form.email} onChange={(e) => set({ email: e.target.value })} /></Field>
                                {pixel?.platform === 'google_ads' && <Field label={tr('Google click ID')} optional><input className="input" value={form.gclid} onChange={(e) => set({ gclid: e.target.value })} /></Field>}
                            </div>
                            {pixel && !pixel.ready && <Notice tone="warn">{tx('This pixel has no test event code. {0}, so the test cannot count as a real conversion.', <Link href="/pixels" className="font-medium underline">{tr('Add one')}</Link>)}</Notice>}
                            <div className="flex gap-2"><Button type="submit" variant="primary" busy={state.busy === 'send'} disabled={!pixel?.ready}>{tr('Send test event')}</Button><Button busy={state.busy === 'preview'} disabled={!pixel} onClick={() => run('preview')}>{tr('Preview payload')}</Button></div>
                        </form>
                    )}
                </Card>
                <Card title={state.preview ? tr('Payload preview') : tr('Result')}>
                    <div aria-live="polite">
                        {state.busy ? <div className="space-y-3"><Skeleton className="h-6 w-32" /><Skeleton className="h-32 w-full" /></div>
                            : state.error ? <ErrorState message={state.error} />
                            : state.preview ? <div className="space-y-3">{state.preview.reason && <Notice tone="warn">{state.preview.reason}</Notice>}{state.preview.payload && <JsonView value={state.preview.payload} />}<p className="text-sm text-muted">{tr('Nothing was sent. Personal fields are shortened here.')}</p></div>
                            : state.result ? <EventBody event={state.result} />
                            : <EmptyState icon="flask" title={tr('No test sent')}>{tr('The platform’s answer appears here.')}</EmptyState>}
                    </div>
                </Card>
            </div>
            <Card title={tr('Recent test events')} className="mt-5" flush>{recent.length ? <EventTable events={recent} onOpen={setOpen} /> : <EmptyState title={tr('No test events yet')} />}</Card>
            <EventDrawer id={open} onClose={() => setOpen(null)} />
        </>
    );
}
