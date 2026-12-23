import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { useState } from 'react';
import { Button, Card, Code, Confirm, ErrorState, Field, Notice, PageHeader } from '@/components/ui';
import { dateTime, errorMessage, platformName } from '@/lib';
import { tr, tx } from '@/i18n';

type Result = { events: number; linked: number; first: string | null; last: string | null; websites: Record<string, number>; sent_to: string[]; unindexed: number };

export default function Privacy({ unindexed }: { unindexed: boolean }) {
    const [person, setPerson] = useState({ email: '', phone: '' });
    const [state, setState] = useState<{ busy?: boolean; error?: string; result?: Result }>({});
    const [confirm, setConfirm] = useState(false);
    const body = { email: person.email || null, phone: person.phone || null };
    const set = (x: Partial<typeof person>) => { setPerson({ ...person, ...x }); setState({}); };
    const search = async () => {
        setState({ busy: true });
        try {
            setState({ result: (await axios.post<Result>('/privacy/search', body)).data });
        } catch (e) {
            setState({ error: errorMessage(e) });
        }
    };
    const r = state.result;
    const total = r ? r.events + r.linked : 0;
    return (
        <>
            <Head title={tr('Personal data')} />
            <PageHeader title={tr('Personal data')} description={tr('Find and delete what is stored about one person, for example when they ask you to.')} />
            <div className="max-w-3xl space-y-5">
                {unindexed && <Notice tone="warn"><p>{tr('Some older events cannot be found yet. Run this once on the server:')}</p><Code>php artisan trackflow:index-identities</Code></Notice>}
                <Card title={tr('Find a person')} description={tr('By either one, or both. What you type is not logged.')}>
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); search(); }}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={tr('Email address')}><input className="input" type="email" autoComplete="off" required={!person.phone} value={person.email} onChange={(e) => set({ email: e.target.value })} /></Field>
                            <Field label={tr('Phone number')}><input className="input" type="tel" autoComplete="off" value={person.phone} onChange={(e) => set({ phone: e.target.value })} /></Field>
                        </div>
                        <Button type="submit" variant="primary" busy={state.busy}>{tr('Search')}</Button>
                    </form>
                </Card>
                {state.error && <ErrorState message={state.error} />}
                {r && (total === 0 ? <Notice>{tr('Nothing is stored about this person. Identities are erased after the retention period, and events without an email or phone number cannot be linked to anyone.')}</Notice> : (
                    <Card title={tr('{0} events found', total.toLocaleString('en-US'))} actions={<Button manage className="text-bad" onClick={() => setConfirm(true)}>{tr('Delete all')}</Button>}>
                        <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                            <dt className="text-muted">{tr('With this email or phone')}</dt><dd>{r.events.toLocaleString('en-US')}</dd>
                            <dt className="text-muted">{tr('Other visits from the same browser')}</dt><dd>{r.linked.toLocaleString('en-US')}</dd>
                            <dt className="text-muted">{tr('Received')}</dt><dd>{dateTime(r.first)} – {dateTime(r.last)}</dd>
                            <dt className="text-muted">{tr('Websites')}</dt><dd>{Object.entries(r.websites).map(([name, n]) => `${name} (${n})`).join(', ')}</dd>
                            <dt className="text-muted">{tr('Sent to')}</dt><dd>{r.sent_to.length ? r.sent_to.map(platformName).join(', ') : tr('No platform')}</dd>
                        </dl>
                        {r.sent_to.length > 0 && <div className="mt-4"><Notice tone="warn">{tx('Deleting here does not delete the copies already sent to {0}. Ask those platforms separately. Database backups also keep a copy until they expire.', r.sent_to.map(platformName).join(', '))}</Notice></div>}
                    </Card>
                ))}
            </div>
            <Confirm open={confirm} onClose={() => setConfirm(false)} busy={state.busy} title={tr("Delete this person's data?")} onConfirm={() => router.delete('/privacy', { data: body, preserveScroll: true, onStart: () => setState((s) => ({ ...s, busy: true })), onSuccess: () => setState({}), onFinish: () => setConfirm(false) })}>{tr('{0} events are deleted with their logs and payloads. This cannot be undone. Daily totals stay, because they contain no personal data.', total.toLocaleString('en-US'))}</Confirm>
        </>
    );
}
