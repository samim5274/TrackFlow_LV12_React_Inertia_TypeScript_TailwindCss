import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge, Button, Card, Code, Confirm, Dialog, Field, Notice, PageHeader, Toggle } from '@/components/ui';
import { ago } from '@/lib';
import { tr } from '@/i18n';

type Role = 'owner' | 'admin' | 'viewer';
type User = { id: number; name: string; email: string; role: Role; is_active: boolean; two_factor: boolean; last_login_at: string | null; is_last_owner: boolean };
const ROLES: Record<Role, [string, string]> = {
    owner: [tr('Owner'), tr('Everything, including users and dashboard access.')],
    admin: [tr('Admin'), tr('Websites, integrations, rules and events. Not users or dashboard access.')],
    viewer: [tr('Viewer'), tr('Sees reports and events. Cannot change anything.')],
};

export default function Users({ users, loginRequired }: { users: User[]; loginRequired: boolean }) {
    const me = usePage().props.app.user;
    const [editing, setEditing] = useState<User | 'new' | null>(null);
    const [confirm, setConfirm] = useState<{ user: User; action: 'reset' | 'delete' } | null>(null);
    const [busy, setBusy] = useState(false);
    const done = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirm(null); } };
    return (
        <>
            <Head title={tr('Users')} />
            <PageHeader title={tr('Users')} description={tr('Who can sign in, and what they may do.')} actions={loginRequired && <Button manage variant="primary" icon="plus" onClick={() => setEditing('new')}>{tr('Add user')}</Button>} />
            {!loginRequired ? (
                <Card title={tr('Login is not in use yet')} description={tr('Everyone who gets past the network and access key settings can change everything.')} className="max-w-3xl">
                    <p className="mb-3 text-sm">{tr('To turn login on, create the first owner on the server. The command asks for the password.')}</p>
                    <Code>php artisan trackflow:user owner</Code>
                </Card>
            ) : (
                <div className="card overflow-x-auto"><table className="table">
                    <thead><tr><th>{tr('Name')}</th><th>{tr('Role')}</th><th>{tr('Two-factor')}</th><th>{tr('Last sign-in')}</th><th>{tr('State')}</th><th><span className="sr-only">{tr('Actions')}</span></th></tr></thead>
                    <tbody>{users.map((u) => (
                        <tr key={u.id}>
                            <td><span className="font-medium">{u.name}</span>{u.id === me?.id && <span className="text-muted">{' '}{tr('(you)')}</span>}<span className="block text-xs text-muted">{u.email}</span></td>
                            <td>{ROLES[u.role][0]}</td>
                            <td>{u.two_factor ? <Badge tone="good" icon="check">{tr('On')}</Badge> : <Badge tone={u.role === 'viewer' ? 'neutral' : 'warn'} icon="minus">{tr('Off')}</Badge>}</td>
                            <td className="text-muted">{ago(u.last_login_at)}</td>
                            <td>{u.is_active ? <Badge tone="good" icon="check">{tr('Active')}</Badge> : <Badge icon="minus">{tr('Inactive')}</Badge>}</td>
                            <td><span className="flex justify-end gap-1.5"><Button manage small onClick={() => setEditing(u)}>{tr('Edit')}</Button>{u.id !== me?.id && <Button manage small onClick={() => setConfirm({ user: u, action: 'reset' })}>{tr('Reset login')}</Button>}{!u.is_last_owner && <Button manage small variant="ghost" className="text-bad" onClick={() => setConfirm({ user: u, action: 'delete' })}>{tr('Delete')}</Button>}</span></td>
                        </tr>
                    ))}</tbody>
                </table></div>
            )}
            <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? tr('Add user') : tr('Edit user')}>{editing && <Editor key={editing === 'new' ? 'new' : editing.id} user={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}</Dialog>
            <Confirm open={confirm?.action === 'reset'} onClose={() => setConfirm(null)} busy={busy} action={tr('Reset login')} title={tr('Reset the login of {0}?', confirm?.user.name)} onConfirm={() => router.post(`/users/${confirm!.user.id}/reset`, {}, done)}>{tr('You get a temporary password to pass on. Two-factor login is turned off and all their devices are signed out.')}</Confirm>
            <Confirm open={confirm?.action === 'delete'} onClose={() => setConfirm(null)} busy={busy} title={tr('Delete {0}?', confirm?.user.name)} onConfirm={() => router.delete(`/users/${confirm!.user.id}`, done)}>{tr('They are signed out at once. Their entries in the audit log are kept.')}</Confirm>
        </>
    );
}

function Editor({ user, onDone }: { user: User | null; onDone: () => void }) {
    const form = useForm({ name: user?.name ?? '', email: user?.email ?? '', role: user?.role ?? ('viewer' as Role), is_active: user?.is_active ?? true });
    return (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); const options = { preserveScroll: true, preserveState: true, onSuccess: onDone }; if (user) form.put(`/users/${user.id}`, options); else form.post('/users', options); }}>
            <Field label={tr('Name')} error={form.errors.name}><input className="input" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label={tr('Email address')} error={form.errors.email}><input className="input" type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
            <Field label={tr('Role')} help={ROLES[form.data.role][1]} error={form.errors.role}><select className="input" value={form.data.role} onChange={(e) => form.setData('role', e.target.value as Role)}>{Object.entries(ROLES).map(([k, [label]]) => <option key={k} value={k}>{label}</option>)}</select></Field>
            {user && <Toggle label={tr('Can sign in')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />}
            {!user && <Notice>{tr('A temporary password is shown once after you save. They choose their own at first sign-in.')}</Notice>}
            <div className="flex justify-end gap-2 pt-2"><Button onClick={onDone}>{tr('Cancel')}</Button><Button type="submit" variant="primary" busy={form.processing}>{user ? tr('Save changes') : tr('Add user')}</Button></div>
        </form>
    );
}
