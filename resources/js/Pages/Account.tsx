import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Badge, Button, Card, CopyButton, Field, Notice, PageHeader } from '@/components/ui';
import { tr } from '@/i18n';

type Props = { email: string; twoFactor: { enabled: boolean; recovery_codes_left: number; setup: { qr: string; secret: string } | null } };

export default function Account({ email, twoFactor }: Props) {
    const { user } = usePage().props.app;
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    return (
        <>
            <Head title={tr('My account')} />
            <PageHeader title={tr('My account')} description={email} />
            <div className="max-w-3xl space-y-5">
                {user?.must_change_password && <Notice tone="warn">{tr('Choose your own password to continue. The temporary one stops working then.')}</Notice>}
                <Card title={tr('Password')}>
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.put('/account/password', { preserveScroll: true, onSuccess: () => form.reset(), onError: () => form.reset('current_password') }); }}>
                        <Field label={tr('Current password')} error={form.errors.current_password}><input className="input" type="password" autoComplete="current-password" required value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} /></Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={tr('New password')} help={tr('At least 10 characters.')} error={form.errors.password}><input className="input" type="password" autoComplete="new-password" required minLength={10} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></Field>
                            <Field label={tr('Repeat the new password')}><input className="input" type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} /></Field>
                        </div>
                        <div className="flex justify-end"><Button type="submit" variant="primary" own busy={form.processing}>{tr('Change password')}</Button></div>
                    </form>
                </Card>
                {!user?.must_change_password && <Card title={tr('Two-factor login')} description={tr('A code from an app on your phone, asked for after your password.')} actions={twoFactor.enabled ? <Badge tone="good" icon="check">{tr('On')}</Badge> : <Badge icon="minus">{tr('Off')}</Badge>}>
                    {twoFactor.enabled ? <Enabled left={twoFactor.recovery_codes_left} /> : twoFactor.setup ? <Setup {...twoFactor.setup} /> : <WithPassword action={tr('Set up')} onSubmit={(data, options) => router.post('/account/two-factor', data, options)} />}
                </Card>}
            </div>
        </>
    );
}

type Submit = (data: { current_password: string }, options: { preserveScroll: boolean; onStart: () => void; onFinish: () => void; onError: (errors: Record<string, string>) => void; onSuccess: () => void }) => void;

/** Security changes ask for the password again. */
function WithPassword({ action, onSubmit, danger }: { action: string; onSubmit: Submit; danger?: boolean }) {
    const form = useForm({ current_password: '' });
    return (
        <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => {
            e.preventDefault();
            onSubmit(form.data, { preserveScroll: true, onStart: () => form.clearErrors(), onFinish: () => {}, onError: (errors) => form.setError('current_password', errors.current_password), onSuccess: () => form.reset() });
        }}>
            <Field label={tr('Current password')} className="min-w-56 flex-1" error={form.errors.current_password}><input className="input" type="password" autoComplete="current-password" required value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} /></Field>
            <Button type="submit" own className={danger ? 'text-bad' : ''}>{action}</Button>
        </form>
    );
}

function Setup({ qr, secret }: { qr: string; secret: string }) {
    const form = useForm({ code: '' });
    return (
        <div className="grid gap-6 sm:grid-cols-[200px_1fr]">
            <img src={qr} width={200} height={200} alt={tr('QR code for your authenticator app')} className="rounded-lg bg-white" />
            <form className="space-y-4 text-sm" onSubmit={(e) => { e.preventDefault(); form.put('/account/two-factor', { preserveScroll: true }); }}>
                <p>{tr('Scan the code with an authenticator app. If you cannot scan it, type this key:')}</p>
                <p className="flex flex-wrap items-center gap-2"><code className="break-all">{secret}</code><CopyButton value={secret} /></p>
                <Field label={tr('6-digit code')} error={form.errors.code}><input className="input font-mono" inputMode="numeric" autoComplete="one-time-code" required value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} /></Field>
                <Button type="submit" variant="primary" own busy={form.processing}>{tr('Turn on')}</Button>
            </form>
        </div>
    );
}

function Enabled({ left }: { left: number }) {
    return (
        <div className="space-y-5">
            <Notice tone={left < 3 ? 'warn' : 'neutral'}>{tr('{0} unused recovery codes. Each one signs you in once if you lose your phone.', left)}</Notice>
            <div><p className="mb-2 text-sm font-medium">{tr('New recovery codes')}</p><WithPassword action={tr('Replace codes')} onSubmit={(data, options) => router.post('/account/two-factor/recovery-codes', data, options)} /></div>
            <div className="border-t pt-5"><p className="mb-2 text-sm font-medium">{tr('Turn off two-factor login')}</p><WithPassword danger action={tr('Turn off')} onSubmit={(data, options) => router.delete('/account/two-factor', { ...options, data })} /></div>
        </div>
    );
}
