import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import type { Toast } from '@/types';
import { Icon, type IconName } from './icons';
import { Badge, Button, CopyButton, Dialog, Notice } from './ui';
import { language, tr } from '@/i18n';

const NAV: { heading: string; items: { href: string; label: string; icon: IconName; need?: 'manage' | 'own' }[] }[] = [
    { heading: tr('Monitor'), items: [
        { href: '/', label: tr('Overview'), icon: 'overview' },
        { href: '/analytics', label: tr('Analytics'), icon: 'chart' },
        { href: '/ad-spend', label: tr('Ad spend'), icon: 'coins' },
        { href: '/events', label: tr('Event manager'), icon: 'bolt' },
        { href: '/logs', label: tr('Event logs'), icon: 'list' },
        { href: '/quality', label: tr('Event quality'), icon: 'check' },
        { href: '/failed', label: tr('Failed events'), icon: 'alert' },
        { href: '/queue', label: tr('Queue'), icon: 'layers' },
    ] },
    { heading: tr('Configure'), items: [
        { href: '/websites', label: tr('Websites'), icon: 'globe' },
        { href: '/integrations', label: tr('Integrations'), icon: 'plug' },
        { href: '/pixels', label: tr('Pixels & credentials'), icon: 'key' },
        { href: '/mappings', label: tr('Event mapping'), icon: 'shuffle' },
        { href: '/rules', label: tr('Tracking rules'), icon: 'pointer' },
        { href: '/test-events', label: tr('Test events'), icon: 'flask' },
    ] },
    { heading: tr('System'), items: [
        { href: '/privacy', label: tr('Personal data'), icon: 'lock', need: 'manage' },
        { href: '/docs', label: tr('API documentation'), icon: 'book' },
        { href: '/settings', label: tr('Settings'), icon: 'settings', need: 'manage' },
        { href: '/users', label: tr('Users'), icon: 'users', need: 'own' },
    ] },
];

function Nav({ onNavigate }: { onNavigate?: () => void }) {
    const { url, props } = usePage();
    const path = url.split('?')[0];
    return (
        <nav aria-label={tr('Main')} className="space-y-6">
            {NAV.map((group) => (
                <div key={group.heading}>
                    <p className="mb-1.5 px-3 text-xs text-muted">{group.heading}</p>
                    <ul className="space-y-0.5">
                        {group.items.filter((item) => !item.need || props.app.can[item.need]).map((item) => {
                            const active = item.href === '/' ? path === '/' : path.startsWith(item.href);
                            return (
                                <li key={item.href}>
                                    <Link href={item.href} onClick={onNavigate} aria-current={active ? 'page' : undefined}
                                        className={`flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm ${active ? 'bg-brand-soft font-medium text-brand' : 'hover:bg-sunken'}`}>
                                        <Icon name={item.icon} className="size-[18px]" />
                                        <span className="flex-1">{item.label}</span>
                                        {item.href === '/failed' && props.app.open_failures > 0 && <Badge tone="bad">{props.app.open_failures > 99 ? '99+' : props.app.open_failures}</Badge>}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );
}

function UserMenu({ onNavigate }: { onNavigate?: () => void }) {
    const user = usePage().props.app.user!;
    return (
        <div className="flex items-center justify-between gap-2 border-t px-4 py-3 text-sm">
            <Link href="/account" onClick={onNavigate} className="min-w-0 hover:underline"><span className="block truncate font-medium">{user.name}</span><span className="block text-xs text-muted">{tr('My account')}</span></Link>
            <Button variant="ghost" small onClick={() => router.post('/logout')}>{tr('Sign out')}</Button>
        </div>
    );
}

function ThemeButton() {
    const [theme, setTheme] = useState(() => document.documentElement.dataset.theme);
    const next = theme === 'dark' ? 'light' : 'dark';
    return (
        <Button variant="ghost" small aria-label={tr('Switch to {0} theme', tr(next))} onClick={() => {
            document.documentElement.dataset.theme = next;
            localStorage.setItem('theme', next);
            setTheme(next);
        }}><Icon name={theme === 'dark' ? 'sun' : 'moon'} /></Button>
    );
}

function LanguageButton() {
    const next = language === 'bn' ? 'en' : 'bn';
    // A full reload, because every loaded text changes.
    return <Button variant="ghost" small lang={next} onClick={() => axios.post('/language', { locale: next }).then(() => location.reload())}>{next === 'bn' ? 'বাংলা' : 'English'}</Button>;
}

function Toasts() {
    const [items, setItems] = useState<(Toast & { id: number })[]>([]);
    const counter = useRef(0);
    useEffect(() => router.on('flash', (event) => {
        const toast = event.detail.flash.toast;
        if (!toast) return;
        const id = ++counter.current;
        setItems((list) => [...list.slice(-2), { ...toast, id }]);
        setTimeout(() => setItems((list) => list.filter((t) => t.id !== id)), toast.type === 'success' ? 5000 : 10000);
    }), []);
    const look = { success: ['check', 'text-good'], warning: ['alert', 'text-warn'], error: ['alert', 'text-bad'] } as const;
    return (
        <div aria-live="polite" className="fixed right-4 bottom-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2">
            {items.map((toast) => (
                <div key={toast.id} role={toast.type === 'error' ? 'alert' : undefined} className="card flex items-start gap-3 p-3.5 text-sm shadow-lg">
                    <Icon name={look[toast.type][0]} className={`mt-0.5 size-4 ${look[toast.type][1]}`} />
                    <p className="min-w-0 flex-1 break-words">{toast.message}</p>
                    <button aria-label={tr('Dismiss')} onClick={() => setItems((list) => list.filter((t) => t.id !== toast.id))}><Icon name="close" className="size-4 text-muted" /></button>
                </div>
            ))}
        </div>
    );
}

/** A new secret is shown exactly once. */
function SecretDialog() {
    const [secret, setSecret] = useState<{ label: string; value: string } | null>(null);
    useEffect(() => router.on('flash', (event) => event.detail.flash.secret && setSecret(event.detail.flash.secret)), []);
    return (
        <Dialog open={secret !== null} onClose={() => setSecret(null)} title={secret?.label ?? ''}>
            <p className="text-sm">{tr('Copy this now and keep it on your server. It is not shown again.')}</p>
            <pre className="code mt-4 break-all whitespace-pre-wrap">{secret?.value}</pre>
            <div className="mt-4 flex justify-end gap-2">
                <CopyButton value={secret?.value ?? ''} />
                <Button small variant="primary" onClick={() => setSecret(null)}>{tr('I have saved it')}</Button>
            </div>
        </Dialog>
    );
}

const Brand = () => (
    <Link href="/" className="flex items-center gap-2 font-semibold">
        <svg viewBox="0 0 24 24" className="size-6 text-brand" aria-hidden="true"><path d="M3 7h8a4 4 0 0 1 4 4v2a4 4 0 0 0 4 4h2M3 17h5" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" /><circle cx="11.500" cy="17" r="2" fill="currentColor" /></svg>
        TrackFlow
    </Link>
);

export default function Layout({ children }: { children: ReactNode }) {
    const { app } = usePage().props;
    const [menu, setMenu] = useState(false);
    const access = { public: tr('Public dashboard'), lan: tr('LAN only'), allowlist: tr('IP allowlist') }[app.access_mode] ?? app.access_mode;
    return (
        <div className="min-h-screen lg:pl-60">
            <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-surface focus:p-3">{tr('Skip to content')}</a>
            <aside className="fixed inset-y-0 left-0 hidden w-60 flex-col border-r bg-surface lg:flex">
                <div className="px-5 py-5"><Brand /></div>
                <div className="flex-1 overflow-y-auto px-2 pb-4"><Nav /></div>
                {app.user && <UserMenu />}
                <div className="flex items-center justify-between border-t px-4 py-3">
                    <Link href={app.can.manage ? '/settings' : '/'} className="flex items-center gap-1.5 text-xs text-muted hover:text-ink">
                        <Icon name={app.access_mode === 'public' && !app.access_key_enabled ? 'alert' : 'lock'} className="size-3.5" />{access}
                    </Link>
                    <span className="flex">
                        {app.access_key_enabled && <Button variant="ghost" small onClick={() => router.post('/access/leave')}>{tr('Lock')}</Button>}
                        <LanguageButton /><ThemeButton />
                    </span>
                </div>
            </aside>
            <div className="sticky top-0 z-20 flex items-center justify-between border-b bg-surface px-4 py-3 lg:hidden">
                <Brand />
                <span className="flex"><LanguageButton /><ThemeButton /><Button variant="ghost" small aria-label={tr('Open menu')} onClick={() => setMenu(true)}><Icon name="menu" className="size-5" /></Button></span>
            </div>
            <Dialog open={menu} onClose={() => setMenu(false)} title={tr('Menu')} side><Nav onNavigate={() => setMenu(false)} />{app.user && <div className="mt-6"><UserMenu onNavigate={() => setMenu(false)} /></div>}</Dialog>
            <main id="main" className="mx-auto max-w-7xl px-4 py-6 sm:px-8 sm:py-8">{!app.can.manage && !app.user?.must_change_password && <div className="mb-5"><Notice>{tr('You are signed in as a viewer: you can look, but not change anything.')}</Notice></div>}{children}</main>
            <Toasts />
            <SecretDialog />
        </div>
    );
}
