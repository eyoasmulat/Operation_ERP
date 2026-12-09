import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, ChevronDown, ExternalLink, Pause, Play, RefreshCw, Settings2, UserPlus } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AuditSummaryWidget from '@/components/audit/audit-summary-widget';
import { ColumnChart, ColumnLabels, HorizontalBars, PieChart, StockMovementChart, StockHealthChart, ProcurementPipelineChart, ProcurementThisMonthChart } from '@/components/dashboard/dashboard-charts';
import { cardClass, Empty, KpiCard, ListRow, MetricChip, Panel, Pill, TaskList, toneDot, toneText } from '@/components/dashboard/dashboard-cards';
import { Button } from '@/components/shadcn/button';
import { getEcho } from '@/lib/echo';
import { cn } from '@/lib/utils';
import type { CatalogueItem, DashboardMetric, DashboardProps } from '@/types/dashboard';
import type { SharedProps } from '../../types';

/** Splits metrics in the order selected in the user's dashboard layout. */
function splitMetrics(metrics: DashboardMetric[], featuredCount: number): { featured: DashboardMetric[]; rest: DashboardMetric[] } {
    const featured = metrics.slice(0, featuredCount);

    return { featured, rest: metrics.filter((m) => !featured.includes(m)) };
}

function greeting(): string {
    const hour = new Date().getHours();

    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
}

function dateRangeHref(path: string, filters: DashboardProps['filters']): string {
    const params = new URLSearchParams();

    if (filters.created_from) {
        params.set('created_from', filters.created_from);
    }

    if (filters.created_to) {
        params.set('created_to', filters.created_to);
    }

    const query = params.toString();

    return query ? `${path}${path.includes('?') ? '&' : '?'}${query}` : path;
}

function Customizer({
    catalogue,
    initial,
    canDefaults,
    filters,
    onClose,
    onOptimisticLayout,
}: {
    catalogue: CatalogueItem[];
    initial: string[];
    canDefaults: boolean;
    filters: DashboardProps['filters'];
    onClose: () => void;
    onOptimisticLayout: (widgets: string[] | null) => void;
}) {
    const [selected, setSelected] = useState<string[]>(initial);
    const [saving, setSaving] = useState<'personal' | 'reset' | 'default' | null>(null);
    const [saveError, setSaveError] = useState<string | null>(null);
    const labels = Object.fromEntries(catalogue.map((c) => [c.key, c.label]));
    const groups = [...new Set(catalogue.map((c) => c.group))];

    const toggle = (key: string) => setSelected((s) => (s.includes(key) ? s.filter((k) => k !== key) : [...s, key]));
    const move = (key: string, by: -1 | 1) =>
        setSelected((s) => {
            const i = s.indexOf(key);
            const j = i + by;

            if (i < 0 || j < 0 || j >= s.length) {
                return s;
            }

            const next = [...s];
            [next[i], next[j]] = [next[j], next[i]];

            return next;
        });

    const payload = { widgets: selected, preferences: { scope: filters.scope, unit: filters.unit } };
    const failLayoutSave = () => {
        onOptimisticLayout(null);
        setSaveError('Your dashboard layout could not be saved. Please try again.');
    };
    const saveLayout = () => {
        setSaving('personal');
        setSaveError(null);
        onOptimisticLayout(selected);
        router.put('/dashboard/layout', payload, {
            preserveScroll: true,
            onSuccess: () => {
                onOptimisticLayout(null);
                onClose();
            },
            onError: failLayoutSave,
            onHttpException: failLayoutSave,
            onNetworkError: failLayoutSave,
            onFinish: () => setSaving(null),
        });
    };

    const resetLayout = () => {
        setSaving('reset');
        setSaveError(null);
        router.delete('/dashboard/layout', {
            preserveScroll: true,
            onSuccess: () => {
                onOptimisticLayout(null);
                onClose();
            },
            onError: () => setSaveError('The default dashboard layout could not be restored. Please try again.'),
            onHttpException: () => setSaveError('The default dashboard layout could not be restored. Please try again.'),
            onNetworkError: () => setSaveError('The default dashboard layout could not be restored. Please try again.'),
            onFinish: () => setSaving(null),
        });
    };

    const saveDefaults = () => {
        setSaving('default');
        setSaveError(null);
        router.put('/dashboard/defaults', payload, {
            preserveScroll: true,
            onSuccess: onClose,
            onError: () => setSaveError('The company default could not be saved. Please try again.'),
            onHttpException: () => setSaveError('The company default could not be saved. Please try again.'),
            onNetworkError: () => setSaveError('The company default could not be saved. Please try again.'),
            onFinish: () => setSaving(null),
        });
    };

    return (
        <section className={`${cardClass} space-y-5`} aria-label="Customize dashboard">
            <div className="grid gap-6 md:grid-cols-2">
                <div className="space-y-3">
                    <h2 className="text-[15px] font-bold">Available widgets</h2>
                    {groups.map((group) => (
                        <fieldset key={group}>
                            <legend className="text-xs font-semibold text-muted-foreground uppercase">{group}</legend>
                            <div className="mt-1 grid gap-1">
                                {catalogue.filter((c) => c.group === group).map((c) => (
                                    <label key={c.key} className="flex items-center gap-2 text-sm">
                                        <input type="checkbox" className="accent-primary" checked={selected.includes(c.key)} onChange={() => toggle(c.key)} />
                                        {c.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                </div>
                <div>
                    <h2 className="mb-2 text-[15px] font-bold">Order on screen</h2>
                    <ol className="space-y-1.5">
                        {selected.map((key, i) => (
                            <li key={key} className="flex items-center gap-2 rounded-xl border border-border bg-background px-3 py-1.5 text-sm">
                                <span className="flex-1">{labels[key] ?? key}</span>
                                <button type="button" onClick={() => move(key, -1)} disabled={i === 0} aria-label={`Move ${labels[key]} up`} className="disabled:opacity-30">
                                    <ArrowUp className="size-4" />
                                </button>
                                <button type="button" onClick={() => move(key, 1)} disabled={i === selected.length - 1} aria-label={`Move ${labels[key]} down`} className="disabled:opacity-30">
                                    <ArrowDown className="size-4" />
                                </button>
                            </li>
                        ))}
                        {selected.length === 0 && <Empty>No widgets selected.</Empty>}
                    </ol>
                </div>
            </div>
            {saveError && <p role="alert" className="text-sm font-medium text-destructive">{saveError}</p>}
            <div className="flex flex-wrap gap-2">
                <Button onClick={saveLayout} disabled={saving !== null}>
                    {saving === 'personal' ? 'Saving…' : 'Save my dashboard'}
                </Button>
                <Button variant="outline" onClick={resetLayout} disabled={saving !== null}>
                    {saving === 'reset' ? 'Restoring…' : 'Reset to default'}
                </Button>
                {canDefaults && (
                    <Button variant="outline" onClick={saveDefaults} disabled={saving !== null}>
                        {saving === 'default' ? 'Saving…' : 'Save as company default'}
                    </Button>
                )}
                <Button variant="ghost" onClick={onClose} disabled={saving !== null}>
                    Cancel
                </Button>
            </div>
        </section>
    );
}

export default function Dashboard() {
    const { auth, dashboard, layout, catalogue, filters, units, settings, realtime, can } = usePage<SharedProps & DashboardProps>().props;
    const [customizing, setCustomizing] = useState(false);
    const [optimisticWidgets, setOptimisticWidgets] = useState<string[] | null>(null);
    const [filterOverride, setFilterOverride] = useState<DashboardProps['filters'] | null>(null);
    const [dateDraftOverride, setDateDraftOverride] = useState<{ from: string; to: string } | null>(null);
    const [filtersPending, setFiltersPending] = useState(false);
    const [filterError, setFilterError] = useState<string | null>(null);
    const [liveEnabled, setLiveEnabled] = useState(true);
    const [liveSyncing, setLiveSyncing] = useState(false);
    const [socketConnected, setSocketConnected] = useState(false);
    const [approvingId, setApprovingId] = useState<string | null>(null);
    const [flashedKeys, setFlashedKeys] = useState<string[]>([]);
    const filterVisit = useRef(0);
    const prevMetricValues = useRef<Record<string, number> | null>(null);
    const pendingHiddenRefresh = useRef(false);
    const busyRef = useRef(false);
    busyRef.current = filtersPending || approvingId !== null || customizing;

    const pollIntervalMs = Math.max(5, realtime?.poll_seconds ?? 10) * 1000;
    const { start: startPoll, stop: stopPoll } = usePoll(
        pollIntervalMs,
        {
            only: ['dashboard'],
            onStart: () => setLiveSyncing(true),
            onFinish: () => setLiveSyncing(false),
        },
        { autoStart: true },
    );

    const refreshLive = useCallback(() => {
        if (busyRef.current) {
            return;
        }
        setLiveSyncing(true);
        router.reload({
            only: ['dashboard'],
            onFinish: () => setLiveSyncing(false),
        });
    }, []);

    const toggleLive = () => {
        if (liveEnabled) {
            stopPoll();
            setLiveEnabled(false);
        } else {
            startPoll();
            setLiveEnabled(true);
            refreshLive();
        }
    };

    // Highlight KPI cards / chips whose numeric values changed on a live refresh.
    useEffect(() => {
        const nextMap: Record<string, number> = {};
        for (const m of dashboard.metrics) {
            nextMap[m.key] = m.value;
        }

        if (prevMetricValues.current !== null) {
            const changed = Object.keys(nextMap).filter(
                (k) => prevMetricValues.current?.[k] !== undefined && prevMetricValues.current[k] !== nextMap[k],
            );
            if (changed.length > 0) {
                setFlashedKeys(changed);
                const t = window.setTimeout(() => setFlashedKeys([]), 2500);
                prevMetricValues.current = nextMap;

                return () => window.clearTimeout(t);
            }
        }

        prevMetricValues.current = nextMap;
    }, [dashboard.generated_at, dashboard.metrics]);

    // Subscribe to zero-data Reverb/Echo private channels scoped to this viewer's user/unit/global reach.
    const channelSignature = (realtime?.channels ?? []).join(',');
    useEffect(() => {
        if (!liveEnabled || !channelSignature) {
            setSocketConnected(false);

            return;
        }

        const echo = getEcho();
        if (!echo) {
            setSocketConnected(false);
            const onFocus = () => {
                if (document.visibilityState === 'visible') {
                    refreshLive();
                }
            };
            document.addEventListener('visibilitychange', onFocus);

            return () => document.removeEventListener('visibilitychange', onFocus);
        }

        setSocketConnected(true);
        const channels = channelSignature.split(',').filter(Boolean);
        let debounceTimer: number | undefined;

        const scheduleRefresh = () => {
            if (document.visibilityState !== 'visible') {
                pendingHiddenRefresh.current = true;

                return;
            }
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(() => {
                refreshLive();
            }, 800);
        };

        for (const ch of channels) {
            echo.private(ch).listen('.dashboard.invalidated', scheduleRefresh);
        }

        const handleVisibility = () => {
            if (document.visibilityState === 'visible' && pendingHiddenRefresh.current) {
                pendingHiddenRefresh.current = false;
                refreshLive();
            }
        };
        document.addEventListener('visibilitychange', handleVisibility);

        return () => {
            window.clearTimeout(debounceTimer);
            document.removeEventListener('visibilitychange', handleVisibility);
            for (const ch of channels) {
                echo.leave(ch);
            }
        };
    }, [channelSignature, liveEnabled, refreshLive]);

    const quickApprove = (id: string, url: string) => {
        setApprovingId(id);
        setFilterError(null);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errs) => {
                    const first = Object.values(errs)[0];
                    if (first) {
                        setFilterError(String(first));
                    }
                },
                onFinish: () => setApprovingId(null),
            },
        );
    };
    const displayedWidgets = optimisticWidgets ?? layout.widgets;
    const displayedFilters = filterOverride ?? filters;
    const dateDraft = dateDraftOverride ?? { from: displayedFilters.created_from ?? '', to: displayedFilters.created_to ?? '' };
    const permissions = auth.permissions ?? [];
    const panels = dashboard.panels;
    const panelOrder = displayedWidgets.filter((k) => k.startsWith('panel.'));
    const { featured, rest } = splitMetrics(dashboard.metrics, settings.featured_metric_count);
    const firstName = (auth.user?.name ?? 'there').split(/\s+/)[0];

    const apply = (next: Partial<DashboardProps['filters']>) => {
        const updated = { ...displayedFilters, ...next };
        const visit = ++filterVisit.current;

        setFilterOverride(updated);
        setFiltersPending(true);
        setFilterError(null);

        const rollbackFilters = () => {
            if (filterVisit.current === visit) {
                setFilterOverride(null);
                setFilterError('Dashboard filters could not be updated. Please try again.');
            }
        };

        router.get('/dashboard', {
            scope: updated.scope,
            unit: updated.unit ?? '',
            created_from: updated.created_from ?? '',
            created_to: updated.created_to ?? '',
        }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (filterVisit.current === visit) {
                    setFilterOverride(null);
                    setDateDraftOverride(null);
                }
            },
            onError: rollbackFilters,
            onHttpException: rollbackFilters,
            onNetworkError: rollbackFilters,
            onFinish: () => {
                if (filterVisit.current === visit) {
                    setFiltersPending(false);
                }
            },
        });
    };

    const renderChart = (key: string) => {
        const points = panels[key as keyof typeof panels];

        if (!Array.isArray(points)) {
            return null;
        }

        switch (key) {
            case 'panel.chart_tasks':
                return (
                    <Panel key={key} title="Tasks by status" href={dateRangeHref('/tasks', displayedFilters)}>
                        <PieChart points={points} />
                    </Panel>
                );
            case 'panel.chart_weekly':
                return (
                    <Panel key={key} title="This week: deliverables" href={dateRangeHref('/weekly-plans?week=current', displayedFilters)} linkLabel="Weekly plans">
                        <ColumnChart points={points} />
                        <ColumnLabels points={points} />
                    </Panel>
                );
            case 'panel.chart_tickets':
                return (
                    <Panel key={key} title="Open tickets by severity" href={dateRangeHref('/tickets', displayedFilters)}>
                        <HorizontalBars points={points} />
                    </Panel>
                );
            case 'panel.inventory_by_category':
                return (
                    <Panel key={key} title="Inventory: Stock by category" href="/inventory/items">
                        <PieChart points={points} />
                    </Panel>
                );
            case 'panel.inventory_by_warehouse':
                return (
                    <Panel key={key} title="Inventory: Items by warehouse" href="/inventory/warehouses">
                        <HorizontalBars points={points} />
                    </Panel>
                );
            case 'panel.inventory_by_status':
                return (
                    <Panel key={key} title="Inventory: Items by status" href="/inventory/items">
                        <PieChart points={points} />
                    </Panel>
                );
            case 'panel.procurement_by_status':
                return (
                    <Panel key={key} title="Procurement: Requisitions by status" href="/procurement/requisitions">
                        <PieChart points={points} />
                    </Panel>
                );
            case 'panel.procurement_orders_by_status':
                return (
                    <Panel key={key} title="Procurement: Orders by status" href="/procurement/orders">
                        <PieChart points={points} />
                    </Panel>
                );
            default:
                return null;
        }
    };

    const renderList = (key: string) => {
        switch (key) {
            case 'panel.my_work': {
                const p = panels['panel.my_work'];

                return (
                    p && (
                        <Panel key={key} title="My work" href={p.href}>
                            <TaskList rows={p.rows} limit={settings.list_limit} empty="Nothing assigned to you right now." />
                        </Panel>
                    )
                );
            }
            case 'panel.deadlines': {
                const p = panels['panel.deadlines'];

                return (
                    p && (
                        <Panel key={key} title="Upcoming deadlines" href={p.href}>
                            <TaskList rows={p.rows} limit={settings.list_limit} empty="No deadlines coming up." />
                        </Panel>
                    )
                );
            }
            case 'panel.attention': {
                const p = panels['panel.attention'];

                return (
                    p && (
                        <Panel key={key} title="Needs attention">
                            {p.items.length === 0 ? (
                                <Empty>Nothing overdue, blocked or critical.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((item, i) => (
                                        <ListRow key={`${item.href}-${i}`} href={item.href} tone={item.tone} title={item.title} meta={item.meta} pill={<Pill tone={item.tone}>{item.type}</Pill>} />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            case 'panel.activity': {
                const p = panels['panel.activity'];

                return (
                    p && (
                        <Panel key={key} title="Recent activity">
                            {p.items.length === 0 ? (
                                <Empty>No recent activity.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((item, i) => (
                                        <ListRow key={i} href={item.href} tone="primary" title={item.text} meta={item.at ? new Date(item.at).toLocaleString() : undefined} />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            case 'panel.notifications': {
                const p = panels['panel.notifications'];

                return (
                    p && (
                        <Panel key={key} title="Notifications and reminders" badge={p.unread > 0 ? <Pill tone="primary">{p.unread} unread</Pill> : undefined}>
                            {p.items.length === 0 ? (
                                <Empty>You are all caught up.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((n) => (
                                        <ListRow key={n.id} href={n.href} tone="primary" title={n.title} meta={n.body ?? undefined} />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            case 'panel.crm_recent_leads': {
                const p = panels['panel.crm_recent_leads'];

                return (
                    p && (
                        <Panel key={key} title="Recent CRM leads" href={p.href}>
                            {p.items.length === 0 ? (
                                <Empty>No leads recorded yet.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((lead) => (
                                        <ListRow
                                            key={lead.id}
                                            href={lead.href}
                                            tone={lead.tone}
                                            title={lead.name}
                                            meta={lead.company}
                                            pill={<Pill tone={lead.tone}>{lead.status}</Pill>}
                                        />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            case 'panel.crm_followups': {
                const p = panels['panel.crm_followups'];

                return (
                    p && (
                        <Panel key={key} title="Upcoming CRM follow-ups" href={p.href}>
                            {p.items.length === 0 ? (
                                <Empty>No upcoming follow-ups scheduled.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((item) => (
                                        <ListRow
                                            key={item.id}
                                            href={item.href}
                                            tone={item.tone}
                                            title={item.title}
                                            meta={item.due_at ? `Due ${new Date(item.due_at).toLocaleDateString()}` : undefined}
                                            pill={item.overdue ? <Pill tone="danger">Overdue</Pill> : <Pill tone="warning">Upcoming</Pill>}
                                        />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            case 'panel.hr_pending_leaves': {
                const p = panels['panel.hr_pending_leaves'];

                return (
                    p && (
                        <Panel key={key} title="Pending leave requests" href={p.href}>
                            {p.items.length === 0 ? (
                                <Empty>No pending leave requests.</Empty>
                            ) : (
                                <ul>
                                    {p.items.slice(0, settings.list_limit).map((lr) => (
                                        <ListRow
                                            key={lr.id}
                                            href={lr.href}
                                            tone={lr.tone}
                                            title={lr.employee}
                                            meta={`${lr.type} · ${lr.dates}`}
                                            pill={<Pill tone="primary">Pending Review</Pill>}
                                        />
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )
                );
            }
            default:
                return null;
        }
    };

    const team = panels['panel.team_performance'];
    const renderPanel = (key: string) => {
        if (key === 'panel.approvals') {
            const p = panels['panel.approvals'];

            return (
                p && (
                    <Panel
                        key={key}
                        title="Waiting on your approval"
                        className="lg:col-span-2"
                        badge={p.total > 0 ? <Pill tone="warning">{p.total} pending</Pill> : <Pill tone="success">Clear</Pill>}
                    >
                        {p.items.length === 0 ? (
                            <Empty>Nothing is waiting on your approval right now.</Empty>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {p.items.slice(0, settings.list_limit * 2).map((item) => {
                                    const isApproving = approvingId === item.id;

                                    return (
                                        <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                            <div className="flex min-w-0 flex-1 items-start gap-3">
                                                <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', toneDot[item.tone])} aria-hidden />
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Pill tone={item.tone}>{item.kind}</Pill>
                                                        <Link href={item.href} className="truncate text-sm font-semibold text-slate-900 hover:text-blue-700 hover:underline">
                                                            {item.title}
                                                        </Link>
                                                    </div>
                                                    {item.meta && <p className="mt-0.5 truncate text-xs text-slate-500">{item.meta}</p>}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                {item.approve_url ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={approvingId !== null}
                                                        onClick={() => quickApprove(item.id, item.approve_url!)}
                                                        className="h-8 bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                                                    >
                                                        <Check className="size-3.5" />
                                                        {isApproving ? 'Approving…' : 'Approve'}
                                                    </Button>
                                                ) : (
                                                    item.action_hint && <Pill tone="neutral">{item.action_hint}</Pill>
                                                )}
                                                <Button variant="outline" size="sm" asChild className="h-8 px-2.5 text-xs">
                                                    <Link href={item.href}>
                                                        Review <ExternalLink className="size-3" />
                                                    </Link>
                                                </Button>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>
                )
            );
        }

        // Handle new structured panels first (not ChartPoint[])
        if (key === 'panel.stock_health') {
            const p = panels['panel.stock_health'];
            return p && (
                <Panel key={key} title="Stock health" href="/inventory/items">
                    <StockHealthChart total={p.total} points={p.points} />
                </Panel>
            );
        }
        if (key === 'panel.stock_movement') {
            const p = panels['panel.stock_movement'];
            return p && (
                <Panel key={key} title="Stock movement" href="/inventory/movements" linkLabel="View ledger" className="lg:col-span-2">
                    <StockMovementChart days={p.days} />
                </Panel>
            );
        }
        if (key === 'panel.procurement_pipeline') {
            const p = panels['panel.procurement_pipeline'];
            return p && (
                <Panel key={key} title="Procurement pipeline" href="/procurement/requisitions">
                    <ProcurementPipelineChart stages={p.stages} requisitionCost={p.requisition_cost} />
                </Panel>
            );
        }
        if (key === 'panel.procurement_this_month') {
            const p = panels['panel.procurement_this_month'];
            return p && (
                <Panel key={key} title={p.title ?? 'This month procurement'} href="/procurement/orders" className="lg:col-span-2">
                    <ProcurementThisMonthChart days={p.days} monthTotal={p.month_total} monthOrders={p.month_orders} periodLabel={p.period_label} />
                </Panel>
            );
        }

        if (key !== 'panel.team_performance') {
            return renderChart(key) ?? renderList(key);
        }

        return (
            team && (
                <Panel key={key} title={`Team performance · last ${team.window_days} days`} className="lg:col-span-2">
                    {team.rows.length === 0 ? (
                        <Empty>No tasks to summarise.</Empty>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr>
                                        <th className="pb-3 pr-3 font-semibold">Department</th>
                                        <th className="px-2 pb-3 font-semibold">Open</th>
                                        <th className="px-2 pb-3 font-semibold">Overdue</th>
                                        <th className="px-2 pb-3 font-semibold">Done</th>
                                        <th className="px-2 pb-3 font-semibold">On-time rate</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border border-t border-border">
                                    {team.rows.map((r) => (
                                        <tr key={r.unit_id}>
                                            <td className="py-3 pr-3 font-semibold">
                                                <Link href={r.href} className="hover:text-primary">{r.unit}</Link>
                                            </td>
                                            <td className="px-2 tabular-nums">{r.open}</td>
                                            <td className={cn('px-2 tabular-nums', r.overdue > 0 && cn('font-bold', toneText.danger))}>{r.overdue}</td>
                                            <td className="px-2 tabular-nums">{r.completed}</td>
                                            <td className="px-2">
                                                {r.on_time_rate === null ? (
                                                    '—'
                                                ) : (
                                                    <span className="flex items-center gap-3">
                                                        <span className="h-1.5 min-w-24 flex-1 rounded-full bg-muted" role="img" aria-label={`${r.on_time_rate}% on time`}>
                                                            <span className={cn('block h-1.5 rounded-full', r.on_time_rate < settings.on_time_warning_threshold ? 'bg-amber-500' : 'bg-emerald-500')} style={{ width: `${r.on_time_rate}%` }} />
                                                        </span>
                                                        <span className="w-10 text-right font-semibold tabular-nums">{r.on_time_rate}%</span>
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            )
        );
    };

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <header className="page-band relative -mx-4 -mt-6 flex flex-col justify-between gap-4 overflow-hidden border-b border-[#DCE7F5] px-4 pt-6 pb-5 sm:-mx-8 sm:px-8 lg:flex-row lg:items-end lg:justify-between">
                    <span className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#0057C6] via-[#1E88E5] to-[#38BDF8]" aria-hidden="true" />
                    <div className="relative z-10">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-2xl font-black tracking-tight text-[#0A1F44] lg:text-[32px] lg:leading-[1.15]">
                                {greeting()}, {firstName}
                            </h1>
                            <div className="inline-flex items-center gap-1.5 rounded-full border border-[#C8DCF8] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#0A1F44] shadow-2xs">
                                <span
                                    className={cn(
                                        'size-2 rounded-full',
                                        !liveEnabled ? 'bg-slate-400' : liveSyncing ? 'animate-ping bg-blue-500' : 'animate-pulse bg-emerald-500',
                                    )}
                                    aria-hidden
                                />
                                <span>
                                    {!liveEnabled
                                        ? 'Paused'
                                        : liveSyncing
                                          ? 'Syncing…'
                                          : socketConnected
                                            ? 'Live · Instant'
                                            : 'Live'}
                                </span>
                                <span className="text-[#5B6B86]">· {new Date(dashboard.generated_at).toLocaleTimeString()}</span>
                                <button
                                    type="button"
                                    onClick={toggleLive}
                                    title={liveEnabled ? 'Pause automatic live updates' : 'Resume automatic live updates'}
                                    aria-label={liveEnabled ? 'Pause live updates' : 'Resume live updates'}
                                    className="ml-0.5 rounded p-0.5 text-[#5B6B86] transition-colors hover:bg-[#E8F1FF] hover:text-[#0057C6]"
                                >
                                    {liveEnabled ? <Pause className="size-3" /> : <Play className="size-3" />}
                                </button>
                                <button
                                    type="button"
                                    onClick={refreshLive}
                                    disabled={liveSyncing || filtersPending}
                                    title="Refresh dashboard now"
                                    aria-label="Refresh dashboard now"
                                    className="rounded p-0.5 text-[#5B6B86] transition-colors hover:bg-[#E8F1FF] hover:text-[#0057C6] disabled:opacity-40"
                                >
                                    <RefreshCw className={cn('size-3', liveSyncing && 'animate-spin')} />
                                </button>
                            </div>
                        </div>
                        <p className="mt-1.5 text-sm text-[#5B6B86]">Here is what needs you today. Everything is limited to what you are allowed to see.</p>
                    </div>

                    <div className="relative z-10 flex flex-wrap items-center gap-2">
                        <div className="inline-flex rounded-[10px] border border-[#C8DCF8] bg-[#F5F8FD] p-[3px] text-[13px] font-medium" role="group" aria-label="Scope">
                            {(['all', 'mine'] as const).map((scope) => (
                                <button
                                    key={scope}
                                    type="button"
                                    aria-pressed={displayedFilters.scope === scope}
                                    onClick={() => apply({ scope })}
                                    className={cn(
                                        'rounded-[7px] px-3 py-1.5 transition-colors',
                                        displayedFilters.scope === scope ? 'bg-white font-bold text-[#0057C6] shadow-xs' : 'text-[#5B6B86] hover:text-[#0A1F44]',
                                    )}
                                >
                                    {scope === 'all' ? 'Everything I can see' : 'Only mine'}
                                </button>
                            ))}
                        </div>
                        {units.length > 0 && (
                            <select
                                aria-label="Department"
                                className="h-10 rounded-[10px] border border-[#C8DCF8] bg-white px-3 text-[13px] font-medium text-[#0A1F44] [&_option]:text-[#0A1F44]"
                                value={displayedFilters.unit ?? ''}
                                onChange={(e) => apply({ unit: e.target.value === '' ? null : Number(e.target.value) })}
                            >
                                <option value="">All departments</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                        )}
                        <div className="flex flex-wrap items-end gap-2 rounded-[10px] border border-[#C8DCF8] bg-white p-2">
                            <label className="grid gap-1 text-[11px] font-semibold text-[#5B6B86]">
                                Created from
                                <input
                                    type="date"
                                    aria-label="Created from"
                                    className="h-8 rounded-md border border-[#C8DCF8] px-2 text-[12px] text-[#0A1F44]"
                                    value={dateDraft.from}
                                    onChange={(e) => setDateDraftOverride({ ...dateDraft, from: e.target.value })}
                                />
                            </label>
                            <label className="grid gap-1 text-[11px] font-semibold text-[#5B6B86]">
                                Created to
                                <input
                                    type="date"
                                    aria-label="Created to"
                                    className="h-8 rounded-md border border-[#C8DCF8] px-2 text-[12px] text-[#0A1F44]"
                                    value={dateDraft.to}
                                    onChange={(e) => setDateDraftOverride({ ...dateDraft, to: e.target.value })}
                                />
                            </label>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={filtersPending}
                                onClick={() => {
                                    if (dateDraft.from && dateDraft.to && dateDraft.from > dateDraft.to) {
                                        setFilterError('The start date must be on or before the end date.');
                                        return;
                                    }

                                    apply({ created_from: dateDraft.from || null, created_to: dateDraft.to || null });
                                }}
                            >
                                Apply dates
                            </Button>
                            {(dateDraft.from || dateDraft.to) && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={filtersPending}
                                    onClick={() => {
                                        setDateDraftOverride({ from: '', to: '' });
                                        apply({ created_from: null, created_to: null });
                                    }}
                                >
                                    Clear dates
                                </Button>
                            )}
                        </div>
                        {permissions.includes('employees.create') && (
                            <Button variant="outline" asChild>
                                <Link href="/employees/create">
                                    <UserPlus /> Add employee
                                </Link>
                            </Button>
                        )}
                        {can.configure && (
                            <Button onClick={() => setCustomizing((v) => !v)} aria-expanded={customizing}>
                                <Settings2 /> Customize
                            </Button>
                        )}
                    </div>
                </header>

                {filterError && (
                    <p role="alert" className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                        {filterError}
                    </p>
                )}

                {customizing && (
                    <Customizer
                        catalogue={catalogue}
                        initial={displayedWidgets}
                        canDefaults={can.manageDefaults}
                        filters={displayedFilters}
                        onClose={() => setCustomizing(false)}
                        onOptimisticLayout={setOptimisticWidgets}
                    />
                )}

                <div
                    aria-busy={filtersPending}
                    className={cn('space-y-6 transition-opacity duration-200', filtersPending && 'opacity-60')}
                >
                {dashboard.metrics.length === 0 && panelOrder.length === 0 && (
                    <Empty>No dashboard widgets are available for your account yet. Ask an administrator for access to a module.</Empty>
                )}

                {featured.length > 0 && (
                    <div className="grid grid-cols-2 gap-4 xl:grid-cols-5">
                        {featured.map((m, i) => (
                            <KpiCard key={m.key} metric={m} hero={i === 0} flashed={flashedKeys.includes(m.key)} />
                        ))}
                    </div>
                )}

                {rest.length > 0 && (
                    <details className="group rounded-2xl border border-[#c8dcf8] bg-gradient-to-b from-white to-[#f7faff] px-5 py-3.5 shadow-card">
                        <summary className="flex cursor-pointer list-none items-center justify-between text-sm font-bold text-[#0a1f44]">
                            <span>
                                More metrics <span className="font-normal text-[#5b6b86]">({rest.length})</span>
                            </span>
                            <ChevronDown className="size-4 text-[#0057C6] transition group-open:rotate-180" aria-hidden />
                        </summary>
                        <div className="mt-3 grid gap-2.5 pb-2 sm:grid-cols-2 xl:grid-cols-3">
                            {rest.map((m) => (
                                <MetricChip key={m.key} metric={m} flashed={flashedKeys.includes(m.key)} />
                            ))}
                        </div>
                    </details>
                )}

                {panelOrder.length > 0 && <div className="grid gap-6 lg:grid-cols-2">{panelOrder.map(renderPanel)}</div>}

                {permissions.includes('audit_logs.view_sensitive') && <AuditSummaryWidget />}
                </div>

                <p className="text-xs text-muted-foreground">
                    Calculated live from current records · {new Date(dashboard.generated_at).toLocaleTimeString()}
                    {layout.source !== 'built-in' && ` · ${layout.source} layout`}
                </p>
            </div>
        </>
    );
}
