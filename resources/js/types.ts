export type Option = { id: number; name: string };
export type Status = 'stored' | 'queued' | 'processing' | 'delivered' | 'partial' | 'failed' | 'processed';
export type DeliveryStatus = 'pending' | 'processing' | 'retrying' | 'delivered' | 'failed' | 'skipped';
export type Json = Record<string, unknown>;

export type Page<T> = {
    data: T[];
    current_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    from: number | null;
    to: number | null;
    total?: number;
};

export type EventRow = {
    id: string;
    event_id: string;
    event_name: string;
    website: string | null;
    source: 'browser' | 'server';
    status: Status;
    is_test: boolean;
    event_time: string;
    received_at: string;
    duration_ms: number | null;
    deliveries: { platform: string; status: DeliveryStatus; http_status: number | null; error: string | null }[];
};

export type DeliveryDetail = {
    id: number;
    platform: string;
    pixel: string;
    mapped_event_name: string | null;
    status: DeliveryStatus;
    is_test: boolean;
    http_status: number | null;
    attempts: number;
    duration_ms: number | null;
    error_code: string | null;
    error: string | null;
    confirmation: string | null;
    request_id: string | null;
    next_retry_at: string | null;
    request: Json | null;
    response: Json | null;
};

export type EventDetail = Omit<EventRow, 'deliveries'> & {
    event_source_url: string | null;
    action_source: string;
    user_data: Json;
    custom_data: Json;
    context: Json;
    consent: Json | null;
    duplicate_count: number;
    timeline: Record<string, string | null>;
    deliveries: DeliveryDetail[];
    logs: { id: number; level: string; stage: string; message: string; context: Json | null; at: string }[];
};

export type Totals = { total: number; delivered: number; failed: number; pending: number; skipped: number; conversions: number };
export type Report = {
    kpis: Totals & { browser: number; server: number; delivery_rate: number | null };
    previous: Totals;
    over_time: (Totals & { date: string })[];
    by_platform: (Totals & { platform: string; rate: number | null })[];
    by_website: (Totals & { label: string; website_id: number })[];
    by_event: (Totals & { label: string })[];
    timezone: string;
};
export type ReportFilters = { from: string; to: string; website_id: number | null; platform: string | null; event_name: string | null };

export type FieldSpec = { key: string; label: string; required: boolean; help: string; multiline?: boolean; placeholder?: string };
export type Platform = {
    key: string;
    label: string;
    credential_fields: FieldSpec[];
    setting_fields: FieldSpec[];
    pixel_field: { label: string; placeholder: string; help: string; test: string };
    target_events: string[];
    default_api_version: string | null;
};

export type Toast = { type: 'success' | 'error' | 'warning'; message: string };

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        flashDataType: { toast?: Toast; secret?: { label: string; value: string } };
        sharedPageProps: { app: { access_mode: string; access_key_enabled: boolean; open_failures: number; websites: Option[]; user: { id: number; name: string; role: string; must_change_password: boolean } | null; can: { manage: boolean; own: boolean } } };
    }
}
