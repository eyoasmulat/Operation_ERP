export type MetricTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

/** Records created in each of the last N seven-day buckets, oldest first. */
export type MetricTrend = {
    points: number[];
    labels: string[];
    change: number | null;
    window: number;
    period: string;
};

export type DashboardMetric = {
    key: string;
    label: string;
    group: string;
    tone: MetricTone;
    hint: string | null;
    value: number;
    href: string;
    trend?: MetricTrend;
};

export type TaskRow = {
    id: number;
    number: string;
    title: string;
    due_date: string | null;
    overdue: boolean;
    priority: string;
    status: string;
    project: string | null;
    href: string;
};

export type ChartPoint = { key: string; label: string; value: number; href: string };

export type ApprovalItem = {
    id: string;
    kind: string;
    tone: MetricTone;
    title: string;
    meta: string;
    at: string | null;
    href: string;
    approve_url: string | null;
    action_hint: string | null;
};

export type DashboardPanels = {
    'panel.approvals'?: { total: number; items: ApprovalItem[] };
    'panel.my_work'?: { href: string; rows: TaskRow[] };
    'panel.deadlines'?: { href: string; rows: TaskRow[] };
    'panel.attention'?: { items: { type: string; tone: MetricTone; title: string; meta: string; href: string }[] };
    'panel.activity'?: { items: { at: string | null; text: string; href: string | null }[] };
    'panel.notifications'?: { unread: number; items: { id: string; title: string; body: string | null; href: string | null; at: string | null }[] };
    'panel.team_performance'?: {
        window_days: number;
        rows: { unit_id: number; unit: string; open: number; overdue: number; completed: number; on_time_rate: number | null; href: string }[];
    };
    'panel.chart_tasks'?: ChartPoint[];
    'panel.chart_tickets'?: ChartPoint[];
    'panel.chart_weekly'?: ChartPoint[];
    'panel.inventory_by_category'?: ChartPoint[];
    'panel.inventory_by_warehouse'?: ChartPoint[];
    'panel.inventory_by_status'?: ChartPoint[];
    'panel.procurement_by_status'?: ChartPoint[];
    'panel.procurement_orders_by_status'?: ChartPoint[];
    'panel.stock_health'?: {
        total: number;
        points: { key: string; label: string; value: number; color: string }[];
    };
    'panel.stock_movement'?: {
        days: { date: string; in: number; out: number }[];
    };
    'panel.procurement_pipeline'?: {
        stages: { key: string; label: string; count: number; color: string }[];
        requisition_cost: string;
    };
    'panel.procurement_this_month'?: {
        days: { date: string; orders: number; value: number }[];
        month_total: string;
        month_orders: number;
        title?: string;
        period_label?: string;
    };
    'panel.crm_recent_leads'?: { href: string; items: { id: number; name: string; company: string; status: string; tone: MetricTone; href: string }[] };
    'panel.crm_followups'?: { href: string; items: { id: number; title: string; due_at: string | null; overdue: boolean; tone: MetricTone; href: string }[] };
    'panel.hr_pending_leaves'?: { href: string; items: { id: number; employee: string; type: string; dates: string; tone: MetricTone; href: string }[] };
};

export type CatalogueItem = { key: string; label: string; kind: 'metric' | 'panel'; group: string };

export type DashboardProps = {
    dashboard: { metrics: DashboardMetric[]; panels: DashboardPanels; generated_at: string };
    layout: { widgets: string[]; preferences: { scope?: string; unit?: number | null }; source: 'personal' | 'default' | 'built-in' };
    catalogue: CatalogueItem[];
    filters: { scope: 'all' | 'mine'; unit: number | null; created_from: string | null; created_to: string | null };
    units: { id: number; name: string }[];
    settings: { featured_metric_count: number; list_limit: number; on_time_warning_threshold: number };
    realtime?: { channels: string[]; poll_seconds?: number };
    can: { configure: boolean; manageDefaults: boolean };
};
