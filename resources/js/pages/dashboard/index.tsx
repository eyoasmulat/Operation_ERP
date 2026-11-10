import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronDown, Settings2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import AuditSummaryWidget from '@/components/audit/audit-summary-widget';
import { ColumnChart, ColumnLabels, DonutChart, HorizontalBars } from '@/components/dashboard/dashboard-charts';
import { cardClass, Empty, KpiCard, ListRow, MetricChip, Panel, Pill, TaskList, toneText } from '@/components/dashboard/dashboard-cards';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';
import type { CatalogueItem, DashboardMetric, DashboardProps } from '@/types/dashboard';
import type { SharedProps } from '../../types';

const FEATURED_COUNT = 4;
const LIST_LIMIT = 5;

/** Picks headline metrics adaptively: classic operational 4 for Superadmin/Ops/Engineers, or domain-specific KPIs for CRM/HR/Support. */
function splitMetrics(metrics: DashboardMetric[]): { featured: DashboardMetric[]; rest: DashboardMetric[] } {
    const prioritySets = [
        // Classic Superadmin / Ops / Software Engineer
        ['tasks.active', 'tasks.overdue', 'tickets.open', 'projects.at_risk'],
        // CRM / Sales
        ['crm.new_leads', 'crm.leads_qualified', 'crm.opportunities_open', 'crm.followups_open', 'crm.followups_overdue'],
        // HR / Attendance
        ['hr.employees_active', 'hr.leave_pending'],
        // Tickets / Support
        ['tickets.open', 'tickets.critical', 'tickets.overdue'],
    ];

    const matchedKeys = new Set<string>();
    const preferred: DashboardMetric[] = [];

    for (const set of prioritySets) {
        for (const key of set) {
            if (!matchedKeys.has(key)) {
                const found = metrics.find((m) => m.key === key);
                if (found) {
                    matchedKeys.add(key);
                    preferred.push(found);
                }
            }
        }
        if (preferred.length >= FEATURED_COUNT) {
            break;
        }
    }

    const filler = metrics.filter((m) => !preferred.includes(m));
    const featured = [...preferred, ...filler].slice(0, FEATURED_COUNT);

    return { featured, rest: metrics.filter((m) => !featured.includes(m)) };
}

function greeting(): string {
    const hour = new Date().getHours();

    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
}

function Customizer({ catalogue, initial, canDefaults, filters, onClose }: { catalogue: CatalogueItem[]; initial: string[]; canDefaults: boolean; filters: DashboardProps['filters']; onClose: () => void }) {
    const [selected, setSelected] = useState<string[]>(initial);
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
    const done = { preserveScroll: true, onSuccess: onClose };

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
            <div className="flex flex-wrap gap-2">
                <Button onClick={() => router.put('/dashboard/layout', payload, done)}>Save my dashboard</Button>
                <Button variant="outline" onClick={() => router.delete('/dashboard/layout', done)}>Reset to default</Button>
                {canDefaults && (
                    <Button variant="outline" onClick={() => router.put('/dashboard/defaults', payload, done)}>
                        Save as company default
                    </Button>
                )}
                <Button variant="ghost" onClick={onClose}>
                    Cancel
                </Button>
            </div>
        </section>
    );
}

export default function Dashboard() {
    const { auth, dashboard, layout, catalogue, filters, units, can } = usePage<SharedProps & DashboardProps>().props;
    const [customizing, setCustomizing] = useState(false);
    const permissions = auth.permissions ?? [];
    const panels = dashboard.panels;
    const panelOrder = layout.widgets.filter((k) => k.startsWith('panel.'));
    const chartKeys = panelOrder.filter((k) => k.startsWith('panel.chart_'));
    const tableKeys: string[] = panelOrder.filter((k) => k === 'panel.team_performance');
    const listKeys = panelOrder.filter((k) => !chartKeys.includes(k) && !tableKeys.includes(k));
    const { featured, rest } = splitMetrics(dashboard.metrics);
    const firstName = (auth.user?.name ?? 'there').split(/\s+/)[0];

    const apply = (next: Partial<DashboardProps['filters']>) =>
        router.get('/dashboard', { scope: next.scope ?? filters.scope, unit: next.unit === undefined ? filters.unit ?? '' : next.unit ?? '' }, { preserveScroll: true, preserveState: true });

    const renderChart = (key: string) => {
        const points = panels[key as keyof typeof panels];

        if (!Array.isArray(points)) {
            return null;
        }

        switch (key) {
            case 'panel.chart_tasks':
                return (
                    <Panel key={key} title="Tasks by status" href="/tasks">
                        <DonutChart points={points} />
                    </Panel>
                );
            case 'panel.chart_weekly':
                return (
                    <Panel key={key} title="This week: deliverables" href="/weekly-plans?week=current" linkLabel="Weekly plans">
                        <ColumnChart points={points} />
                        <ColumnLabels points={points} />
                    </Panel>
                );
            case 'panel.chart_tickets':
                return (
                    <Panel key={key} title="Open tickets by severity" href="/tickets">
                        <HorizontalBars points={points} />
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
                            <TaskList rows={p.rows} limit={LIST_LIMIT} empty="Nothing assigned to you right now." />
                        </Panel>
                    )
                );
            }
            case 'panel.deadlines': {
                const p = panels['panel.deadlines'];

                return (
                    p && (
                        <Panel key={key} title="Upcoming deadlines" href={p.href}>
                            <TaskList rows={p.rows} limit={LIST_LIMIT} empty="No deadlines coming up." />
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
                                    {p.items.slice(0, LIST_LIMIT).map((item, i) => (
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
                                    {p.items.slice(0, LIST_LIMIT).map((item, i) => (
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
                                    {p.items.slice(0, LIST_LIMIT).map((n) => (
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
                                    {p.items.slice(0, LIST_LIMIT).map((lead) => (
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
                                    {p.items.slice(0, LIST_LIMIT).map((item) => (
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
                                    {p.items.slice(0, LIST_LIMIT).map((lr) => (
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

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <header className="page-band relative -mx-4 -mt-6 flex flex-col justify-between gap-4 overflow-hidden border-b border-[#DCE7F5] px-4 pt-6 pb-5 sm:-mx-8 sm:px-8 lg:flex-row lg:items-end lg:justify-between">
                    <span className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#0057C6] via-[#1E88E5] to-[#38BDF8]" aria-hidden="true" />
                    <div className="relative z-10">
                        <h1 className="text-2xl font-black tracking-tight text-[#0A1F44] lg:text-[32px] lg:leading-[1.15]">
                            {greeting()}, {firstName}
                        </h1>
                        <p className="mt-1.5 text-sm text-[#5B6B86]">Here is what needs you today. Everything is limited to what you are allowed to see.</p>
                    </div>

                    <div className="relative z-10 flex flex-wrap items-center gap-2">
                        <div className="inline-flex rounded-[10px] border border-[#C8DCF8] bg-[#F5F8FD] p-[3px] text-[13px] font-medium" role="group" aria-label="Scope">
                            {(['all', 'mine'] as const).map((scope) => (
                                <button
                                    key={scope}
                                    type="button"
                                    aria-pressed={filters.scope === scope}
                                    onClick={() => apply({ scope })}
                                    className={cn(
                                        'rounded-[7px] px-3 py-1.5 transition-colors',
                                        filters.scope === scope ? 'bg-white font-bold text-[#0057C6] shadow-xs' : 'text-[#5B6B86] hover:text-[#0A1F44]',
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
                                value={filters.unit ?? ''}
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

                {customizing && (
                    <Customizer catalogue={catalogue} initial={layout.widgets} canDefaults={can.manageDefaults} filters={filters} onClose={() => setCustomizing(false)} />
                )}

                {dashboard.metrics.length === 0 && panelOrder.length === 0 && (
                    <Empty>No dashboard widgets are available for your account yet. Ask an administrator for access to a module.</Empty>
                )}

                {featured.length > 0 && (
                    <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                        {featured.map((m, i) => (
                            <KpiCard key={m.key} metric={m} hero={i === 0} />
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
                                <MetricChip key={m.key} metric={m} />
                            ))}
                        </div>
                    </details>
                )}

                {chartKeys.length > 0 && <div className="grid gap-6 lg:grid-cols-2">{chartKeys.map(renderChart)}</div>}

                {listKeys.length > 0 && <div className="grid gap-6 lg:grid-cols-2">{listKeys.map(renderList)}</div>}

                {tableKeys.length > 0 && team && (
                    <Panel title={`Team performance · last ${team.window_days} days`}>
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
                                                    <Link href={r.href} className="hover:text-primary">
                                                        {r.unit}
                                                    </Link>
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
                                                                <span className={cn('block h-1.5 rounded-full', r.on_time_rate < 80 ? 'bg-amber-500' : 'bg-emerald-500')} style={{ width: `${r.on_time_rate}%` }} />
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
                )}

                {permissions.includes('audit_logs.view_sensitive') && <AuditSummaryWidget />}

                <p className="text-xs text-muted-foreground">
                    Calculated live from current records · {new Date(dashboard.generated_at).toLocaleTimeString()}
                    {layout.source !== 'built-in' && ` · ${layout.source} layout`}
                </p>
            </div>
        </>
    );
}
