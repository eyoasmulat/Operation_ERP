export type AuditSeverity = 'info' | 'notice' | 'warning' | 'critical';

export type AuditEntry = {
    id: number;
    created_at: string | null;
    actor: string;
    actor_id: number | null;
    module: string | null;
    action: string | null;
    label: string | null;
    description: string | null;
    subject: { type: string; id: number | null; url: string | null };
    old: Record<string, unknown> | null;
    new: Record<string, unknown> | null;
    properties: Record<string, unknown> | null;
    masked: boolean;
    reason: string | null;
    ip_address: string | null;
    severity: AuditSeverity;
    outcome: 'success' | 'denied' | 'failed';
    is_sensitive: boolean;
    retention_class: string;
    legal_hold: boolean;
    source: string | null;
    request_id: string | null;
    batch_uuid: string | null;
    route_name: string | null;
    http_method: string | null;
    user_agent: string | null;
};

export type AuditFilters = {
    user_id?: string;
    action?: string;
    module?: string;
    severity?: string;
    outcome?: string;
    source?: string;
    subject_type?: string;
    subject_id?: string;
    ip?: string;
    request_id?: string;
    batch_uuid?: string;
    q?: string;
    from?: string;
    to?: string;
};

export type AuditOptions = {
    users: { value: string; label: string }[];
    modules: string[];
    actions: string[];
    severities: string[];
    outcomes: string[];
    sources: string[];
};
