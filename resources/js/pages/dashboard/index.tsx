import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Settings2, UserPlus } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import AuditSummaryWidget from '@/components/audit/audit-summary-widget';
import { Button } from '@/components/shadcn/button';
import type { CatalogueItem, ChartPoint, DashboardProps, MetricTone, TaskRow } from '@/types/dashboard';
import type { SharedProps } from '../../types';

const toneText: Record<MetricTone, string> = {
    neutral: 'text-foreground',
    primary: 'text-primary',
    success: 'text-emerald-700',
    warning: 'text-amber-700',
    danger: 'text-red-700',
};

const toneBar: Record<MetricTone, string> = {
    neutral: 'bg-primary',
    primary: 'bg-primary',
    success: 'bg-emerald-600',
    warning: 'bg-amber-500',
    danger: 'bg-red-600',
};

const cardClass = 'rounded-2xl border border-border bg-card p-4';

function Panel({ title, href, linkLabel = 'View all', children }: { title: string; href?: string; linkLabel?: string; children: ReactNode }) {
    return (
        <section className={cardClass} aria-label={title}>
            <div className="mb-3 flex items-center justify-between gap-2">
                <h2 className="text-sm font-semibold">{title}</h2>
                {href && (
                    <Link href={href} className="text-xs font-semibold text-primary hover:underline">
                        {linkLabel}
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

function TaskList({ rows, empty }: { rows: TaskRow[]; empty: string }) {
    if (rows.length === 0) {
        return <Empty>{empty}</Empty>;
    }

    return (
        <ul className="divide-y divide-border">
            {rows.map((row) => (
                <li key={row.id} className="py-2">
                    <Link href={row.href} className="block hover:text-primary">
                        <span className="text-sm font-medium">{row.title}</span>
                        <span className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                            <span className="font-mono">{row.number}</span>
                            {row.project && <span>{row.project}</span>}
                            <span className={row.overdue ? 'font-semibold text-red-700' : ''}>
                                {row.due_date ? `${row.overdue ? 'Overdue · ' : 'Due '}${row.due_date}` : 'No date'}
                            </span>
                            <span>{row.status}</span>
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function Bars({ points }: { points: ChartPoint[] }) {
    const max = Math.max(1, ...points.map((p) => p.value));

    if (points.every((p) => p.value === 0)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    return (
        <ul className="space-y-2">
            {points.map((p) => (
                <li key={p.key}>
                    <Link href={p.href} className="group block">
                        <div className="flex justify-between text-xs">
                            <span className="group-hover:text-primary">{p.label}</span>
                            <span className="font-semibold tabular-nums">{p.value}</span>
                        </div>
                        <div className="mt-1 h-2 rounded-full bg-muted" role="img" aria-label={`${p.label}: ${p.value}`}>
                            <div className="h-2 rounded-full bg-primary" style={{ width: `${(p.value / max) * 100}%` }} />
                        </div>
                    </Link>
                </li>
            ))}
        </ul>
    );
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
        <section className={`${cardClass} space-y-4`} aria-label="Customize dashboard">
            <div className="grid gap-6 md:grid-cols-2">
                <div className="space-y-3">
                    <h2 className="text-sm font-semibold">Available widgets</h2>
                    {groups.map((group) => (
                        <fieldset key={group}>
                            <legend className="text-xs font-semibold text-muted-foreground uppercase">{group}</legend>
                            <div className="mt-1 grid gap-1">
                                {catalogue.filter((c) => c.group === group).map((c) => (
                                    <label key={c.key} className="flex items-center gap-2 text-sm">
                                        <input type="checkbox" checked={selected.includes(c.key)} onChange={() => toggle(c.key)} />
                                        {c.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                </div>
                <div>
                    <h2 className="mb-2 text-sm font-semibold">Order on screen</h2>
                    <ol className="space-y-1">
                        {selected.map((key, i) => (
                            <li key={key} className="flex items-center gap-2 rounded-lg border border-border px-2 py-1 text-sm">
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

    const apply = (next: Partial<DashboardProps['filters']>) =>
        router.get('/dashboard', { scope: next.scope ?? filters.scope, unit: next.unit === undefined ? filters.unit ?? '' : next.unit ?? '' }, { preserveScroll: true, preserveState: true });

    const renderPanel = (key: string) => {
        const p_my_work = panels['panel.my_work'];
        const p_deadlines = panels['panel.deadlines'];
        const p_attention = panels['panel.attention'];
        const p_activity = panels['panel.activity'];
        const p_notifications = panels['panel.notifications'];
        const p_team_performance = panels['panel.team_performance'];
        const p_chart_tasks = panels['panel.chart_tasks'];
        const p_chart_tickets = panels['panel.chart_tickets'];
        const p_chart_weekly = panels['panel.chart_weekly'];
        switch (key) {
            case 'panel.my_work':
                return p_my_work && (
                    <Panel key={key} title="My work" href={p_my_work.href}>
                        <TaskList rows={p_my_work.rows} empty="Nothing assigned to you right now." />
                    </Panel>
                );
            case 'panel.deadlines':
                return p_deadlines && (
                    <Panel key={key} title="Upcoming deadlines" href={p_deadlines.href}>
                        <TaskList rows={p_deadlines.rows} empty="No deadlines coming up." />
                    </Panel>
                );
            case 'panel.attention':
                return p_attention && (
                    <Panel key={key} title="Needs attention">
                        {p_attention.items.length === 0 ? (
                            <Empty>Nothing overdue, blocked or critical.</Empty>
                        ) : (
                            <ul className="divide-y divide-border">
                                {p_attention.items.map((item, i) => (
                                    <li key={`${item.href}-${i}`} className="py-2">
                                        <Link href={item.href} className="block hover:text-primary">
                                            <span className={`text-xs font-semibold ${toneText[item.tone]}`}>{item.type}</span>
                                            <span className="block text-sm font-medium">{item.title}</span>
                                            <span className="text-xs text-muted-foreground">{item.meta}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                );
            case 'panel.activity':
                return p_activity && (
                    <Panel key={key} title="Recent activity">
                        {p_activity.items.length === 0 ? (
                            <Empty>No recent activity.</Empty>
                        ) : (
                            <ul className="space-y-2 text-sm">
                                {p_activity.items.map((item, i) => (
                                    <li key={i}>
                                        {item.href ? <Link href={item.href} className="hover:text-primary">{item.text}</Link> : item.text}
                                        {item.at && <span className="block text-xs text-muted-foreground">{new Date(item.at).toLocaleString()}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                );
            case 'panel.notifications':
                return p_notifications && (
                    <Panel key={key} title={`Notifications and reminders${p_notifications.unread ? ` (${p_notifications.unread} unread)` : ''}`}>
                        {p_notifications.items.length === 0 ? (
                            <Empty>You are all caught up.</Empty>
                        ) : (
                            <ul className="divide-y divide-border">
                                {p_notifications.items.map((n) => (
                                    <li key={n.id} className="py-2 text-sm">
                                        {n.href ? <Link href={n.href} className="font-medium hover:text-primary">{n.title}</Link> : <span className="font-medium">{n.title}</span>}
                                        {n.body && <span className="block text-xs text-muted-foreground">{n.body}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                );
            case 'panel.team_performance':
                return p_team_performance && (
                    <Panel key={key} title={`Team and department performance (last ${p_team_performance.window_days} days)`}>
                        {p_team_performance.rows.length === 0 ? (
                            <Empty>No tasks to summarise.</Empty>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="text-xs text-muted-foreground">
                                        <tr>
                                            <th className="py-1 pr-3 font-semibold">Unit</th>
                                            <th className="px-2 font-semibold">Open</th>
                                            <th className="px-2 font-semibold">Overdue</th>
                                            <th className="px-2 font-semibold">Done</th>
                                            <th className="px-2 font-semibold">On time</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {p_team_performance.rows.map((r) => (
                                            <tr key={r.unit_id}>
                                                <td className="py-1.5 pr-3"><Link href={r.href} className="hover:text-primary">{r.unit}</Link></td>
                                                <td className="px-2 tabular-nums">{r.open}</td>
                                                <td className={`px-2 tabular-nums ${r.overdue ? 'font-semibold text-red-700' : ''}`}>{r.overdue}</td>
                                                <td className="px-2 tabular-nums">{r.completed}</td>
                                                <td className="px-2 tabular-nums">{r.on_time_rate === null ? '—' : `${r.on_time_rate}%`}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Panel>
                );
            case 'panel.chart_tasks':
                return p_chart_tasks && <Panel key={key} title="Tasks by status"><Bars points={p_chart_tasks} /></Panel>;
            case 'panel.chart_tickets':
                return p_chart_tickets && <Panel key={key} title="Open tickets by severity"><Bars points={p_chart_tickets} /></Panel>;
            case 'panel.chart_weekly':
                return p_chart_weekly && <Panel key={key} title="This week: deliverables by status"><Bars points={p_chart_weekly} /></Panel>;
            default:
                return null;
        }
    };

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 border-b border-border pb-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Dashboard</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Welcome, {auth.user?.name ?? 'User'}. Everything here is limited to what you are allowed to see.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <div className="inline-flex rounded-lg border border-border p-0.5 text-sm" role="group" aria-label="Scope">
                            {(['all', 'mine'] as const).map((scope) => (
                                <button
                                    key={scope}
                                    type="button"
                                    aria-pressed={filters.scope === scope}
                                    onClick={() => apply({ scope })}
                                    className={`rounded-md px-3 py-1 ${filters.scope === scope ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    {scope === 'all' ? 'Everything I can see' : 'Only mine'}
                                </button>
                            ))}
                        </div>
                        {units.length > 0 && (
                            <select
                                aria-label="Department"
                                className="rounded-lg border border-border bg-background px-2 py-1.5 text-sm"
                                value={filters.unit ?? ''}
                                onChange={(e) => apply({ unit: e.target.value === '' ? null : Number(e.target.value) })}
                            >
                                <option value="">All departments</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>{u.name}</option>
                                ))}
                            </select>
                        )}
                        {permissions.includes('employees.create') && (
                            <Button variant="outline" asChild>
                                <Link href="/employees/create"><UserPlus /> Add employee</Link>
                            </Button>
                        )}
                        {can.configure && (
                            <Button variant="outline" onClick={() => setCustomizing((v) => !v)} aria-expanded={customizing}>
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

                {dashboard.metrics.length > 0 && (
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
                        {dashboard.metrics.map((m) => (
                            <Link key={m.key} href={m.href} className={`${cardClass} block transition hover:border-primary hover:shadow-sm`} title={m.hint ?? undefined}>
                                <div className="text-xs font-medium text-muted-foreground">{m.label}</div>
                                <div className={`mt-1 text-3xl font-bold tabular-nums ${m.value > 0 ? toneText[m.tone] : 'text-foreground'}`}>{m.value}</div>
                                <div className={`mt-2 h-1 w-8 rounded-full ${toneBar[m.tone]}`} aria-hidden />
                            </Link>
                        ))}
                    </div>
                )}

                {panelOrder.length > 0 && <div className="grid gap-4 lg:grid-cols-2">{panelOrder.map(renderPanel)}</div>}

                <AuditSummaryWidget />

                <p className="text-xs text-muted-foreground">
                    Calculated live from current records · {new Date(dashboard.generated_at).toLocaleTimeString()}
                    {layout.source !== 'built-in' && ` · ${layout.source} layout`}
                </p>
            </div>
        </>
    );
}
