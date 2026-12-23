import axios from 'axios';
import { language, tr } from './i18n';

/** Digits stay Latin, so IDs, amounts and dates compare easily with the platforms. */
const DATES = language === 'bn' ? 'bn-BD-u-nu-latn' : 'en-GB';

export const PLATFORMS: Record<string, { name: string; color: string }> = {
    // The color belongs to the platform, so filters never repaint it.
    meta: { name: 'Meta', color: 'var(--series-1)' },
    google_ads: { name: 'Google Ads', color: 'var(--series-2)' },
    tiktok: { name: 'TikTok', color: 'var(--series-3)' },
    snapchat: { name: 'Snapchat', color: 'var(--series-4)' },
    webhook: { name: 'Webhook', color: 'var(--series-5)' },
};

export const platformName = (key: string) => PLATFORMS[key]?.name ?? key;

export const number = (value: number) => value.toLocaleString('en-US');

export const compact = (value: number) =>
    value < 10000 ? number(value) : new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(value);

export const dateTime = (value: string | null | undefined) =>
    value ? new Date(value).toLocaleString(DATES, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—';

/** Report days are calendar dates, so they must not shift with the browser timezone. */
export const day = (value: string) => new Date(value + 'T00:00:00Z').toLocaleDateString(DATES, { day: 'numeric', month: 'short', timeZone: 'UTC' });

export function ago(value: string | null | undefined): string {
    if (!value) return tr('never');
    const seconds = Math.max(0, (Date.now() - new Date(value).getTime()) / 1000);
    if (seconds < 60) return tr('just now');
    if (seconds < 3600) return tr('{0} min ago', Math.floor(seconds / 60));
    if (seconds < 86400) return tr('{0} h ago', Math.floor(seconds / 3600));
    const days = Math.floor(seconds / 86400);
    return tr(days === 1 ? '{0} day ago' : '{0} days ago', days);
}

export const duration = (ms: number | null) => (ms === null ? '—' : ms < 1000 ? `${ms} ms` : ms < 60000 ? tr('{0} s', (ms / 1000).toFixed(1)) : tr('{0} min', Math.round(ms / 60000)));

/** Removes empty values so URLs stay short. */
export const clean = <T extends object>(params: T) =>
    Object.fromEntries(Object.entries(params).filter(([, v]) => v !== null && v !== '' && v !== undefined)) as Record<string, string | number>;

/** First message of a failed JSON request. */
export function errorMessage(error: unknown): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
        return Object.values(data?.errors ?? {})[0]?.[0] ?? data?.message ?? tr('The server could not be reached.');
    }
    return tr('Something went wrong.');
}
