import { Link, usePage } from '@inertiajs/react';
import { cloneElement, useEffect, useId, useRef, useState, type ButtonHTMLAttributes, type ReactElement, type ReactNode } from 'react';
import { platformName, PLATFORMS } from '@/lib';
import type { DeliveryStatus, Page, Status } from '@/types';
import { Icon, type IconName } from './icons';
import { tr } from '@/i18n';

export function PageHeader({ title, description, actions }: { title: string; description?: ReactNode; actions?: ReactNode }) {
    return (
        <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
                <h1 className="text-xl font-semibold text-balance">{title}</h1>
                {description && <p className="mt-1 max-w-2xl text-sm text-muted">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </header>
    );
}

export function Card({ title, description, actions, children, className = '', flush = false }: { title?: string; description?: ReactNode; actions?: ReactNode; children?: ReactNode; className?: string; flush?: boolean }) {
    return (
        <section className={`card min-w-0 ${className}`}>
            {(title || actions) && (
                <div className="flex items-start justify-between gap-3 px-5 pt-4 pb-3">
                    <div className="min-w-0 flex-1">
                        <h2 className="text-sm font-semibold">{title}</h2>
                        {description && <p className="mt-0.5 text-sm text-muted">{description}</p>}
                    </div>
                    {actions && <div className="shrink-0">{actions}</div>}
                </div>
            )}
            <div className={flush ? '' : `px-5 pb-5 ${title ? '' : 'pt-5'}`}>{children}</div>
        </section>
    );
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'ghost' | 'danger'; small?: boolean; icon?: IconName; busy?: boolean; /** Changes data, so viewers do not see it. Submit buttons are this by default. */ manage?: boolean; /** A viewer may use it, for example on their own account. */ own?: boolean };

export function Button({ variant = 'secondary', small, icon, busy, children, className = '', disabled, type = 'button', manage = type === 'submit', own, ...rest }: ButtonProps) {
    const { can } = usePage().props.app;
    if (manage && !own && !can.manage) return null;
    return (
        <button type={type} disabled={disabled || busy} aria-busy={busy || undefined} className={`btn btn-${variant} ${small ? 'btn-sm' : ''} ${className}`} {...rest}>
            {icon && <Icon name={busy ? 'refresh' : icon} className={`size-4 ${busy ? 'animate-spin' : ''}`} />}
            {children}
        </button>
    );
}

/** Labels its control and ties help and error text to it. */
export function Field({ label, error, help, optional, children, className = '' }: { label: string; error?: string; help?: ReactNode; optional?: boolean; children: ReactElement<Record<string, unknown>>; className?: string }) {
    const id = useId();
    return (
        <div className={className}>
            <label htmlFor={id} className="label">
                {label}
                {optional && <span className="font-normal text-muted">{' '}{tr('(optional)')}</span>}
            </label>
            {cloneElement(children, { id, 'aria-invalid': error ? true : undefined, 'aria-describedby': error || help ? `${id}-note` : undefined })}
            {error ? <p id={`${id}-note`} className="field-error">{error}</p> : help && <p id={`${id}-note`} className="mt-1.5 text-[0.8125rem] text-muted">{help}</p>}
        </div>
    );
}

/** One entry per line. Blank lines are dropped when the field loses focus. */
export function Lines({ value, onChange, rows = 3, ...rest }: { value: string[]; onChange: (value: string[]) => void; rows?: number; id?: string; placeholder?: string }) {
    const [text, setText] = useState(value.join('\n'));
    const parse = (input: string) => [...new Set(input.split('\n').map((line) => line.trim()).filter(Boolean))];
    return <textarea className="input font-mono" rows={rows} spellCheck={false} value={text} onChange={(e) => { setText(e.target.value); onChange(parse(e.target.value)); }} onBlur={() => setText(parse(text).join('\n'))} {...rest} />;
}

export function Toggle({ label, help, checked, onChange, disabled }: { label: string; help?: string; checked: boolean; onChange: (value: boolean) => void; disabled?: boolean }) {
    const id = useId();
    return (
        <div className="flex items-start justify-between gap-4 py-2.5">
            <div className="min-w-0">
                <span id={id} className="text-sm font-medium">{label}</span>
                {help && <p className="mt-0.5 text-[0.8125rem] text-muted">{help}</p>}
            </div>
            <Switch labelledBy={id} checked={checked} onChange={onChange} disabled={disabled} />
        </div>
    );
}

export function Switch({ checked, onChange, disabled, label, labelledBy }: { checked: boolean; onChange: (value: boolean) => void; disabled?: boolean; label?: string; labelledBy?: string }) {
    const { can } = usePage().props.app;
    return (
        <button type="button" role="switch" aria-checked={checked} aria-label={label} aria-labelledby={labelledBy} disabled={disabled || !can.manage} onClick={() => onChange(!checked)}
            className={`relative h-6 w-10 shrink-0 rounded-full transition-colors disabled:opacity-50 ${checked ? 'bg-brand' : 'bg-line-strong'}`}>
            <span className={`absolute top-0.5 left-0.5 size-5 rounded-full bg-surface transition-transform ${checked ? 'translate-x-4' : ''}`} />
        </button>
    );
}

type Tone = 'good' | 'warn' | 'bad' | 'neutral';
const TONES: Record<Tone, string> = {
    good: 'bg-good-soft text-good',
    warn: 'bg-warn-soft text-warn',
    bad: 'bg-bad-soft text-bad',
    neutral: 'bg-sunken text-muted',
};

export function Badge({ tone = 'neutral', icon, children, title }: { tone?: Tone; icon?: IconName; children: ReactNode; title?: string }) {
    return (
        <span title={title} className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ${TONES[tone]}`}>
            {icon && <Icon name={icon} className="size-3" />}
            {children}
        </span>
    );
}

const STATUS: Record<Status | DeliveryStatus, { tone: Tone; icon: IconName; label: string }> = {
    delivered: { tone: 'good', icon: 'check', label: tr('Delivered') },
    failed: { tone: 'bad', icon: 'close', label: tr('Failed') },
    partial: { tone: 'warn', icon: 'alert', label: tr('Partly delivered') },
    retrying: { tone: 'warn', icon: 'refresh', label: tr('Retrying') },
    pending: { tone: 'neutral', icon: 'clock', label: tr('Pending') },
    stored: { tone: 'neutral', icon: 'clock', label: tr('Stored') },
    queued: { tone: 'neutral', icon: 'clock', label: tr('Queued') },
    processing: { tone: 'neutral', icon: 'clock', label: tr('Processing') },
    processed: { tone: 'neutral', icon: 'minus', label: tr('No destination') },
    skipped: { tone: 'neutral', icon: 'minus', label: tr('Skipped') },
};

export function StatusBadge({ status }: { status: Status | DeliveryStatus }) {
    const s = STATUS[status];
    return <Badge tone={s.tone} icon={s.icon}>{s.label}</Badge>;
}

export function PlatformTag({ platform }: { platform: string }) {
    return (
        <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
            <span className="size-2 rounded-full" style={{ background: PLATFORMS[platform]?.color ?? 'var(--status-neutral)' }} />
            {platformName(platform)}
        </span>
    );
}

export function EmptyState({ icon = 'layers', title, children, action }: { icon?: IconName; title: string; children?: ReactNode; action?: ReactNode }) {
    return (
        <div className="px-6 py-12 text-center">
            <Icon name={icon} className="mx-auto size-7 text-muted" />
            <p className="mt-3 text-sm font-medium">{title}</p>
            {children && <p className="mx-auto mt-1 max-w-md text-sm text-muted">{children}</p>}
            {action && <div className="mt-4 flex justify-center">{action}</div>}
        </div>
    );
}

export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
    return (
        <div role="alert" className="rounded-lg bg-bad-soft p-4 text-sm text-bad">
            <p>{message}</p>
            {onRetry && <Button small className="mt-3 text-ink" onClick={onRetry}>{tr('Try again')}</Button>}
        </div>
    );
}

export const Skeleton = ({ className = 'h-4 w-full' }: { className?: string }) => <div aria-hidden="true" className={`animate-pulse rounded bg-sunken ${className}`} />;

export function Pagination<T>({ page }: { page: Page<T> }) {
    if (!page.prev_page_url && !page.next_page_url) return null;
    const item = (url: string | null, label: string) =>
        url ? <Link href={url} preserveScroll preserveState className="btn btn-secondary btn-sm">{label}</Link> : <span className="btn btn-secondary btn-sm opacity-50" aria-disabled="true">{label}</span>;
    return (
        <nav aria-label={tr('Pagination')} className="flex items-center justify-between gap-3 border-t px-5 py-3 text-sm text-muted">
            <span>{page.from}–{page.to}{page.total !== undefined && tr(' of {0}', page.total.toLocaleString('en-US'))}</span>
            <span className="flex gap-2 text-ink">{item(page.prev_page_url, tr('Previous'))}{item(page.next_page_url, tr('Next'))}</span>
        </nav>
    );
}

/** Native dialog: focus trap, Escape and inert background come from the browser. */
export function Dialog({ open, onClose, title, children, side = false, wide = false }: { open: boolean; onClose: () => void; title: string; children: ReactNode; side?: boolean; wide?: boolean }) {
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    useEffect(() => {
        const dialog = ref.current;
        if (open && !dialog?.open) dialog?.showModal();
        if (!open && dialog?.open) dialog.close();
    }, [open]);
    return (
        <dialog ref={ref} aria-labelledby={titleId} onClose={onClose} onMouseDown={(e) => e.target === ref.current && onClose()}
            className={side
                ? 'ml-auto h-dvh max-h-none w-full max-w-2xl border-l bg-surface'
                : `m-auto max-h-[90dvh] w-[calc(100%-2rem)] rounded-xl border bg-surface ${wide ? 'max-w-3xl' : 'max-w-lg'}`}>
            {open && (
                <div className={side ? 'min-h-full' : ''}>
                    <div className="sticky top-0 z-10 flex items-center justify-between gap-4 border-b bg-surface px-5 py-3.5">
                        <h2 id={titleId} className="min-w-0 truncate font-semibold">{title}</h2>
                        <Button variant="ghost" small aria-label={tr('Close')} onClick={onClose} className="-mr-2"><Icon name="close" /></Button>
                    </div>
                    <div className="p-5">{children}</div>
                </div>
            )}
        </dialog>
    );
}

export function Confirm({ open, onClose, onConfirm, title, children, action = tr('Delete'), busy, danger = true, disabled }: { open: boolean; onClose: () => void; onConfirm: () => void; title: string; children: ReactNode; action?: string; busy?: boolean; danger?: boolean; disabled?: boolean }) {
    return (
        <Dialog open={open} onClose={onClose} title={title}>
            <div className="text-sm">{children}</div>
            <div className="mt-6 flex justify-end gap-2">
                <Button onClick={onClose}>{tr('Cancel')}</Button>
                <Button manage variant={danger ? 'danger' : 'primary'} busy={busy} disabled={disabled} onClick={onConfirm}>{action}</Button>
            </div>
        </Dialog>
    );
}

export function CopyButton({ value, label = tr('Copy') }: { value: string; label?: string }) {
    const [state, setState] = useState<'idle' | 'copied' | 'failed'>('idle');
    const copy = async () => {
        let ok = true;
        try {
            await navigator.clipboard.writeText(value);
        } catch {
            // The clipboard API needs https; LAN installs often use http.
            const area = document.createElement('textarea');
            area.value = value;
            (document.querySelector('dialog[open]') ?? document.body).append(area);
            area.select();
            ok = document.execCommand('copy');
            area.remove();
        }
        setState(ok ? 'copied' : 'failed');
        setTimeout(() => setState('idle'), 1800);
    };
    return (
        <Button small icon={state === 'copied' ? 'check' : 'copy'} onClick={copy}>
            <span aria-live="polite">{state === 'copied' ? tr('Copied') : state === 'failed' ? tr('Select and copy') : label}</span>
        </Button>
    );
}

export function Code({ children, copy = true }: { children: string; copy?: boolean }) {
    return (
        <div className="relative">
            <pre className="code" tabIndex={0}>{children}</pre>
            {copy && <div className="mt-2 flex justify-end"><CopyButton value={children} /></div>}
        </div>
    );
}

export const JsonView = ({ value }: { value: unknown }) => <pre className="code max-h-80" tabIndex={0}>{JSON.stringify(value, null, 2)}</pre>;

export function Notice({ tone = 'neutral', children }: { tone?: Tone; children: ReactNode }) {
    return <div className={`rounded-lg px-4 py-3 text-sm ${tone === 'neutral' ? 'bg-sunken text-ink' : TONES[tone]}`}>{children}</div>;
}
