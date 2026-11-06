import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    ExternalLink,
    Play,
    RefreshCw,
    Sliders,
    UserCheck,
    Users,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type Agent = {
    id: number;
    name: string;
    email: string;
    is_available: boolean;
    max_active_leads: number | null;
    effective_max_leads: number;
    active_leads_count: number;
    status: 'available' | 'unavailable' | 'at_capacity';
    eligible_sources: string[];
};

type RecentAssignment = {
    id: number;
    lead_id: number;
    lead_name: string;
    lead_number: string;
    assigned_to: string;
    assigned_by: string;
    strategy: string;
    reason: string | null;
    assigned_at: string;
};

type UnassignedLead = {
    id: number;
    number: string;
    name: string;
    email: string | null;
    company: string | null;
    source: string;
    status: string;
    score_badge: string;
    created_at: string | null;
};

type Props = {
    agents: Agent[];
    settings: {
        enabled: boolean;
        strategy: 'round_robin' | 'load_balanced';
        max_active_leads: number;
    };
    unassigned_count: number;
    unassigned_leads?: UnassignedLead[];
    recent_assignments: RecentAssignment[];
    can_manage: boolean;
};

export default function LeadAssignmentIndex({
    agents,
    settings,
    unassigned_count,
    unassigned_leads = [],
    recent_assignments,
    can_manage,
}: Props) {
    const [runningBatch, setRunningBatch] = useState(false);
    const [selectedStrategy, setSelectedStrategy] = useState(settings.strategy);
    const [editingAgentId, setEditingAgentId] = useState<number | null>(null);
    const [customCap, setCustomCap] = useState<string>('');

    // Global settings form
    const settingsForm = useForm({
        enabled: settings.enabled,
        strategy: settings.strategy,
        max_active_leads: settings.max_active_leads,
    });

    const handleSaveSettings = (e: FormEvent) => {
        e.preventDefault();
        settingsForm.post('/crm/leads/assignment/settings', {
            preserveScroll: true,
        });
    };

    const handleRunBatch = () => {
        if (!confirm(`Run batch assignment for ${unassigned_count} unassigned leads using ${selectedStrategy.replace('_', ' ')}?`)) {
            return;
        }
        setRunningBatch(true);
        router.post(
            '/crm/leads/assignment/run',
            { strategy: selectedStrategy },
            {
                preserveScroll: true,
                onFinish: () => setRunningBatch(false),
            }
        );
    };

    const handleToggleAvailability = (agent: Agent) => {
        router.patch(
            `/crm/leads/assignment/capacities/${agent.id}`,
            {
                is_available: !agent.is_available,
                max_active_leads: agent.max_active_leads,
            },
            { preserveScroll: true }
        );
    };

    const handleSaveCapacity = (agentId: number) => {
        const val = customCap === '' ? null : parseInt(customCap, 10);
        const agent = agents.find((a) => a.id === agentId);
        if (!agent) return;

        router.patch(
            `/crm/leads/assignment/capacities/${agentId}`,
            {
                is_available: agent.is_available,
                max_active_leads: val,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditingAgentId(null),
            }
        );
    };

    const handleQuickAssign = (leadId: number, agentId: number) => {
        if (!agentId) return;
        router.post(
            `/crm/leads/${leadId}/reassign`,
            {
                new_assigned_to_id: agentId,
                reason: 'Direct assignment from queue',
            },
            { preserveScroll: true }
        );
    };

    const availableCount = agents.filter((a) => a.is_available).length;
    const atCapacityCount = agents.filter((a) => a.status === 'at_capacity').length;

    return (
        <>
            <Head title="CRM · Lead Assignment & Capacity" />

            <div className="space-y-6">
                <FlashMessage />

                <PageHeader
                    variant="hero"
                    title="Lead Assignment & Agent Capacity"
                    description="Configure automated assignment routing, agent availability, active lead ceilings, and manual queue dispatch."
                    breadcrumbs={[
                        { label: 'CRM', href: '/crm/customers' },
                        { label: 'Leads', href: '/crm/leads' },
                        { label: 'Assignment & Capacity' },
                    ]}
                    actions={
                        can_manage && (
                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    onClick={() => router.reload()}
                                    title="Refresh status"
                                >
                                    <RefreshCw className="mr-1.5 size-4" /> Refresh
                                </Button>
                                {unassigned_count > 0 && (
                                    <Button
                                        onClick={handleRunBatch}
                                        disabled={runningBatch || availableCount === 0}
                                        className="bg-primary text-primary-foreground hover:bg-primary/90"
                                    >
                                        <Play className="mr-1.5 size-4" />
                                        {runningBatch ? 'Assigning...' : `Auto-Assign (${unassigned_count})`}
                                    </Button>
                                )}
                            </div>
                        )
                    }
                />

                {/* Metrics row */}
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <Users className="size-4 text-primary" /> CRM Agents
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">{agents.length}</div>
                        <div className="mt-1 text-xs text-muted-foreground">{availableCount} active & ready</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-emerald-600">
                            <UserCheck className="size-4" /> Available Capacity
                        </div>
                        <div className="mt-2 text-2xl font-bold text-emerald-700">{availableCount}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Agents accepting new leads</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-amber-600">
                            <AlertCircle className="size-4" /> Unassigned Leads
                        </div>
                        <div className="mt-2 text-2xl font-bold text-amber-700">{unassigned_count}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Pending assignment queue</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-rose-600">
                            <Sliders className="size-4" /> At Lead Limit
                        </div>
                        <div className="mt-2 text-2xl font-bold text-rose-700">{atCapacityCount}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Reached maximum active leads</div>
                    </div>
                </div>

                {/* Global Settings & Dispatch Bar */}
                {can_manage && (
                    <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border pb-4">
                            <div>
                                <h3 className="text-base font-bold text-foreground">Global Auto-Assignment Configuration</h3>
                                <p className="text-xs text-muted-foreground">
                                    Define default distribution algorithm and active lead caps applied on intake.
                                </p>
                            </div>

                            <div className="flex items-center gap-3">
                                <span className="text-xs font-medium text-muted-foreground">Manual Dispatch:</span>
                                <select
                                    value={selectedStrategy}
                                    onChange={(e) => setSelectedStrategy(e.target.value as 'round_robin' | 'load_balanced')}
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-xs shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    <option value="round_robin">Round Robin</option>
                                    <option value="load_balanced">Load Balanced (Lowest Workload)</option>
                                </select>
                                <Button
                                    size="sm"
                                    onClick={handleRunBatch}
                                    disabled={runningBatch || unassigned_count === 0}
                                    variant="outline"
                                >
                                    <Play className="mr-1.5 size-3.5" /> Run Queue Now
                                </Button>
                            </div>
                        </div>

                        <form onSubmit={handleSaveSettings} className="grid grid-cols-1 gap-4 sm:grid-cols-4 items-end">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Auto-Assignment</label>
                                <select
                                    value={settingsForm.data.enabled ? '1' : '0'}
                                    onChange={(e) => settingsForm.setData('enabled', e.target.value === '1')}
                                    className="h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    <option value="1">Enabled (Assign on intake)</option>
                                    <option value="0">Disabled (Hold in unassigned queue)</option>
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Default Strategy</label>
                                <select
                                    value={settingsForm.data.strategy}
                                    onChange={(e) => settingsForm.setData('strategy', e.target.value as 'round_robin' | 'load_balanced')}
                                    className="h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    <option value="round_robin">Round Robin (Sequential)</option>
                                    <option value="load_balanced">Load Balanced (Workload)</option>
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Default Cap (Leads)</label>
                                <Input
                                    type="number"
                                    min="1"
                                    max="500"
                                    value={settingsForm.data.max_active_leads}
                                    onChange={(e) => settingsForm.setData('max_active_leads', parseInt(e.target.value, 10) || 50)}
                                />
                            </div>

                            <div>
                                <Button type="submit" disabled={settingsForm.processing} className="w-full">
                                    Save Default Settings
                                </Button>
                            </div>
                        </form>
                    </div>
                )}

                {/* Agents & Capacity Table */}
                <div className="rounded-2xl border border-border bg-card shadow-2xs overflow-hidden">
                    <div className="border-b border-border p-5">
                        <h2 className="text-base font-bold text-foreground">CRM Agent Capacities & Availability</h2>
                        <p className="text-xs text-muted-foreground">
                            Toggle individual agent intake availability and set specific active lead ceilings.
                        </p>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase text-muted-foreground">
                                <tr>
                                    <th className="py-3 px-5">Agent</th>
                                    <th className="py-3 px-4">Status</th>
                                    <th className="py-3 px-4">Active Leads</th>
                                    <th className="py-3 px-4">Capacity Limit</th>
                                    <th className="py-3 px-4">Workload %</th>
                                    <th className="py-3 px-5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {agents.map((agent) => {
                                    const percent = Math.min(100, Math.round((agent.active_leads_count / agent.effective_max_leads) * 100));
                                    const isEditing = editingAgentId === agent.id;

                                    return (
                                        <tr key={agent.id} className="hover:bg-muted/20 transition-colors">
                                            <td className="py-3.5 px-5">
                                                <div className="font-medium text-foreground">{agent.name}</div>
                                                <div className="text-xs text-muted-foreground">{agent.email}</div>
                                            </td>

                                            <td className="py-3.5 px-4">
                                                {agent.status === 'available' && (
                                                    <Badge className="bg-emerald-50 text-emerald-700 border-emerald-200">
                                                        <CheckCircle2 className="mr-1 size-3" /> Available
                                                    </Badge>
                                                )}
                                                {agent.status === 'at_capacity' && (
                                                    <Badge className="bg-rose-50 text-rose-700 border-rose-200">
                                                        <AlertCircle className="mr-1 size-3" /> At Cap ({agent.active_leads_count})
                                                    </Badge>
                                                )}
                                                {agent.status === 'unavailable' && (
                                                    <Badge variant="outline" className="text-muted-foreground">
                                                        Unavailable
                                                    </Badge>
                                                )}
                                            </td>

                                            <td className="py-3.5 px-4">
                                                <span className="font-semibold text-foreground">{agent.active_leads_count}</span>
                                                <span className="text-xs text-muted-foreground ml-1">leads</span>
                                            </td>

                                            <td className="py-3.5 px-4">
                                                {isEditing ? (
                                                    <div className="flex items-center gap-1.5">
                                                        <Input
                                                            type="number"
                                                            min="1"
                                                            max="500"
                                                            placeholder={`Def (${settings.max_active_leads})`}
                                                            className="h-8 w-24 text-xs"
                                                            value={customCap}
                                                            onChange={(e) => setCustomCap(e.target.value)}
                                                        />
                                                        <Button size="sm" className="h-8 text-xs" onClick={() => handleSaveCapacity(agent.id)}>
                                                            Save
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-8 text-xs"
                                                            onClick={() => setEditingAgentId(null)}
                                                        >
                                                            Cancel
                                                        </Button>
                                                    </div>
                                                ) : (
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-sm font-medium">
                                                            {agent.max_active_leads !== null
                                                                ? `${agent.max_active_leads} (custom)`
                                                                : `${settings.max_active_leads} (default)`}
                                                        </span>
                                                        {can_manage && (
                                                            <button
                                                                onClick={() => {
                                                                    setEditingAgentId(agent.id);
                                                                    setCustomCap(agent.max_active_leads !== null ? String(agent.max_active_leads) : '');
                                                                }}
                                                                className="text-xs text-primary hover:underline font-medium"
                                                            >
                                                                Edit
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                            </td>

                                            <td className="py-3.5 px-4 min-w-[140px]">
                                                <div className="flex items-center gap-2">
                                                    <div className="h-2 w-24 overflow-hidden rounded-full bg-muted">
                                                        <div
                                                            className={`h-full rounded-full ${
                                                                percent >= 100
                                                                    ? 'bg-rose-500'
                                                                    : percent >= 80
                                                                    ? 'bg-amber-500'
                                                                    : 'bg-emerald-500'
                                                            }`}
                                                            style={{ width: `${percent}%` }}
                                                        />
                                                    </div>
                                                    <span className="text-xs font-semibold text-muted-foreground">{percent}%</span>
                                                </div>
                                            </td>

                                            <td className="py-3.5 px-5 text-right">
                                                {can_manage && (
                                                    <Button
                                                        size="sm"
                                                        variant={agent.is_available ? 'outline' : 'default'}
                                                        onClick={() => handleToggleAvailability(agent)}
                                                    >
                                                        {agent.is_available ? 'Set Unavailable' : 'Set Available'}
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}

                                {agents.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="py-8 text-center text-sm text-muted-foreground">
                                            No eligible CRM users or agents found. Ensure staff accounts have CRM roles or permissions.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Unassigned Leads Queue */}
                <div className="rounded-2xl border border-border bg-card shadow-2xs overflow-hidden">
                    <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border p-5">
                        <div className="flex items-center gap-2">
                            <AlertCircle className="size-4 text-amber-600" />
                            <div>
                                <h2 className="text-base font-bold text-foreground">
                                    Unassigned Leads Queue ({unassigned_count})
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Inbound prospects awaiting triage, team assignment, or round-robin dispatch.
                                </p>
                            </div>
                        </div>

                        <Button asChild variant="outline" size="sm">
                            <Link href="/crm/leads?assignment=unassigned">
                                View All in Leads Table <ExternalLink className="ml-1.5 size-3.5" />
                            </Link>
                        </Button>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase text-muted-foreground">
                                <tr>
                                    <th className="py-3 px-5">Lead</th>
                                    <th className="py-3 px-4">Company</th>
                                    <th className="py-3 px-4">Source</th>
                                    <th className="py-3 px-4">Score</th>
                                    <th className="py-3 px-4">Created</th>
                                    <th className="py-3 px-5 text-right">Assign Lead</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {unassigned_leads.map((lead) => (
                                    <tr key={lead.id} className="hover:bg-muted/20">
                                        <td className="py-3 px-5">
                                            <Link
                                                href={`/crm/leads/${lead.id}`}
                                                className="font-semibold text-primary hover:underline"
                                            >
                                                {lead.name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">{lead.number}</div>
                                        </td>
                                        <td className="py-3 px-4 text-muted-foreground">{lead.company || '—'}</td>
                                        <td className="py-3 px-4">{lead.source}</td>
                                        <td className="py-3 px-4">
                                            <Badge
                                                variant="outline"
                                                className={`capitalize text-xs ${
                                                    lead.score_badge === 'hot'
                                                        ? 'border-rose-300 text-rose-700 bg-rose-50'
                                                        : lead.score_badge === 'warm'
                                                        ? 'border-amber-300 text-amber-700 bg-amber-50'
                                                        : 'text-muted-foreground'
                                                }`}
                                            >
                                                {lead.score_badge}
                                            </Badge>
                                        </td>
                                        <td className="py-3 px-4 text-xs text-muted-foreground">{lead.created_at}</td>
                                        <td className="py-3 px-5 text-right">
                                            {can_manage && (
                                                <select
                                                    defaultValue=""
                                                    onChange={(e) => {
                                                        const val = parseInt(e.target.value, 10);
                                                        if (val) handleQuickAssign(lead.id, val);
                                                    }}
                                                    className="h-8 rounded-md border border-input bg-transparent px-2 text-xs shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                                >
                                                    <option value="" disabled>
                                                        Assign to agent...
                                                    </option>
                                                    {agents
                                                        .filter((a) => a.is_available)
                                                        .map((a) => (
                                                            <option key={a.id} value={a.id}>
                                                                {a.name} ({a.active_leads_count}/{a.effective_max_leads})
                                                            </option>
                                                        ))}
                                                </select>
                                            )}
                                        </td>
                                    </tr>
                                ))}

                                {unassigned_leads.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="py-6 text-center text-sm text-emerald-700 font-medium">
                                            🎉 Zero unassigned leads! All inbound prospects have been assigned.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Recent Assignment History Audit */}
                <div className="rounded-2xl border border-border bg-card shadow-2xs overflow-hidden">
                    <div className="border-b border-border p-5">
                        <div className="flex items-center gap-2">
                            <Clock className="size-4 text-primary" />
                            <h2 className="text-base font-bold text-foreground">Recent Assignment Activity</h2>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Immutable audit trail of lead dispatches, strategy execution, and routing history.
                        </p>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase text-muted-foreground">
                                <tr>
                                    <th className="py-3 px-5">Lead</th>
                                    <th className="py-3 px-4">Assigned Agent</th>
                                    <th className="py-3 px-4">Strategy</th>
                                    <th className="py-3 px-4">Assigned By</th>
                                    <th className="py-3 px-4">Reason</th>
                                    <th className="py-3 px-5 text-right">When</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {recent_assignments.map((item) => (
                                    <tr key={item.id} className="hover:bg-muted/20">
                                        <td className="py-3 px-5">
                                            <span className="font-semibold text-foreground">{item.lead_name}</span>
                                            <span className="text-xs text-muted-foreground ml-1.5">{item.lead_number}</span>
                                        </td>
                                        <td className="py-3 px-4 font-medium text-foreground">{item.assigned_to}</td>
                                        <td className="py-3 px-4">
                                            <Badge variant="outline" className="capitalize text-xs">
                                                {item.strategy.replace('_', ' ')}
                                            </Badge>
                                        </td>
                                        <td className="py-3 px-4 text-xs text-muted-foreground">{item.assigned_by}</td>
                                        <td className="py-3 px-4 text-xs text-muted-foreground">{item.reason || 'Automated routing'}</td>
                                        <td className="py-3 px-5 text-right text-xs text-muted-foreground">{item.assigned_at}</td>
                                    </tr>
                                ))}

                                {recent_assignments.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="py-6 text-center text-sm text-muted-foreground">
                                            No recent assignment activity recorded.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

LeadAssignmentIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

