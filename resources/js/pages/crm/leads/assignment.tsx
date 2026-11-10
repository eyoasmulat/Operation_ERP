import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    Clock,
    Download,
    ExternalLink,
    Play,
    Sliders,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useCallback, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type Props = {
    stats: {
        total_agents: number;
        available_count: number;
        at_capacity_count: number;
        unassigned_count: number;
    };
    available_agents: { id: number; name: string }[];
    settings: {
        enabled: boolean;
        strategy: 'round_robin' | 'load_balanced';
        max_active_leads: number;
    };
    can_manage: boolean;
};

const agentColumns: YajraColumn[] = [
    { data: 'agent', title: 'Agent', orderable: true },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'active_leads', title: 'Active Leads', orderable: true, searchable: false },
    { data: 'capacity_limit', title: 'Capacity Limit', orderable: false, searchable: false },
    { data: 'workload', title: 'Workload %', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const unassignedColumns: YajraColumn[] = [
    { data: 'lead', title: 'Lead', orderable: true },
    { data: 'company', title: 'Company', orderable: true },
    { data: 'source', title: 'Source', orderable: false },
    { data: 'score', title: 'Score', orderable: false, searchable: false },
    { data: 'created', title: 'Created', orderable: true, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const historyColumns: YajraColumn[] = [
    { data: 'lead', title: 'Lead', orderable: false },
    { data: 'assigned_to', title: 'Assigned Agent', orderable: false },
    { data: 'strategy', title: 'Strategy', orderable: true, searchable: false },
    { data: 'assigned_by', title: 'Assigned By', orderable: false },
    { data: 'reason', title: 'Reason', orderable: false },
    { data: 'when', title: 'When', orderable: true, searchable: false, className: 'text-right' },
];

export default function LeadAssignmentIndex({
    stats,
    available_agents = [],
    settings,
    can_manage,
}: Props) {
    const [runningBatch, setRunningBatch] = useState(false);
    const [selectedStrategy, setSelectedStrategy] = useState(settings.strategy);
    const [reloadKey, setReloadKey] = useState(0);

    // Filters for each table
    const [agentStatusFilter, setAgentStatusFilter] = useState('');
    const [historyStrategyFilter, setHistoryStrategyFilter] = useState('');

    // Dialog state for editing an agent's capacity limit
    const [editingAgent, setEditingAgent] = useState<{ id: number; name: string; cap: string } | null>(null);
    const [customCap, setCustomCap] = useState<string>('');

    // Dialog state for assigning an unassigned lead
    const [assigningLead, setAssigningLead] = useState<{ id: number; name: string } | null>(null);
    const [selectedAssignee, setSelectedAssignee] = useState<string>('');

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
            onSuccess: () => setReloadKey((k) => k + 1),
        });
    };

    const handleRunBatch = () => {
        if (!confirm(`Run batch assignment for ${stats.unassigned_count} unassigned leads using ${selectedStrategy.replace('_', ' ')}?`)) {
            return;
        }
        setRunningBatch(true);
        router.post(
            '/crm/leads/assignment/run',
            { strategy: selectedStrategy },
            {
                preserveScroll: true,
                onFinish: () => {
                    setRunningBatch(false);
                    setReloadKey((k) => k + 1);
                },
            }
        );
    };

    const handleToggleAvailability = (agentId: number, currentlyAvailable: boolean) => {
        router.patch(
            `/crm/leads/assignment/capacities/${agentId}`,
            {
                is_available: !currentlyAvailable,
            },
            {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
            }
        );
    };

    const handleSaveCapacity = (e: FormEvent) => {
        e.preventDefault();
        if (!editingAgent) return;
        const val = customCap === '' ? null : parseInt(customCap, 10);

        router.patch(
            `/crm/leads/assignment/capacities/${editingAgent.id}`,
            {
                max_active_leads: val,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingAgent(null);
                    setReloadKey((k) => k + 1);
                },
            }
        );
    };

    const handleQuickAssign = (e: FormEvent) => {
        e.preventDefault();
        if (!assigningLead || !selectedAssignee) return;

        router.post(
            `/crm/leads/${assigningLead.id}/reassign`,
            {
                new_assigned_to_id: parseInt(selectedAssignee, 10),
                reason: 'Direct assignment from workbench queue',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setAssigningLead(null);
                    setSelectedAssignee('');
                    setReloadKey((k) => k + 1);
                },
            }
        );
    };

    const onAgentAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'toggle-available') {
            handleToggleAvailability(Number(data.id), data.available === '1');
        } else if (action === 'edit-cap') {
            setEditingAgent({
                id: Number(data.id),
                name: data.name || '',
                cap: data.cap || '',
            });
            setCustomCap(data.cap || '');
        }
    }, []);

    const onUnassignedAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'assign-lead') {
            setAssigningLead({
                id: Number(data.id),
                name: data.name || 'Lead',
            });
            setSelectedAssignee(available_agents[0]?.id ? String(available_agents[0].id) : '');
        }
    }, [available_agents]);

    function handleExportAgents(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('#crm-agent-capacities-table_filter input, .yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(agentStatusFilter ? { status: agentStatusFilter } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const url = `/crm/leads/assignment/agents/export?${params.toString()}`;
        if (queue) {
            router.get(url, {}, { preserveScroll: true });
        } else {
            window.location.href = url;
        }
    }

    function handleExportUnassigned(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('#crm-unassigned-leads-table_filter input, .yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const url = `/crm/leads/assignment/unassigned/export?${params.toString()}`;
        if (queue) {
            router.get(url, {}, { preserveScroll: true });
        } else {
            window.location.href = url;
        }
    }

    function handleExportHistory(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('#crm-assignment-history-table_filter input, .yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(historyStrategyFilter ? { strategy: historyStrategyFilter } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const url = `/crm/leads/assignment/history/export?${params.toString()}`;
        if (queue) {
            router.get(url, {}, { preserveScroll: true });
        } else {
            window.location.href = url;
        }
    }

    const agentToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Status"
                value={agentStatusFilter}
                onChange={(e) => setAgentStatusFilter(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                <option value="available">Status: Available</option>
                <option value="at_capacity">Status: At Cap</option>
                <option value="unavailable">Status: Unavailable</option>
            </select>

            {agentStatusFilter && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setAgentStatusFilter('')}
                    className="h-10 text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 h-3.5 w-3.5" />
                    Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-10 text-xs font-medium">
                        <Download className="mr-1.5 h-3.5 w-3.5" />
                        Export
                        <ChevronDown className="ml-1 h-3 w-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs">Quick Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportAgents('csv')}>
                        Download as CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportAgents('xlsx')}>
                        Download as Excel
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportAgents('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportAgents('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    const unassignedToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Button asChild variant="outline" size="sm" className="h-10 text-xs">
                <Link href="/crm/leads?assignment=unassigned">
                    View in Leads Table <ExternalLink className="ml-1.5 size-3.5" />
                </Link>
            </Button>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-10 text-xs font-medium">
                        <Download className="mr-1.5 h-3.5 w-3.5" />
                        Export
                        <ChevronDown className="ml-1 h-3 w-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs">Quick Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportUnassigned('csv')}>
                        Download as CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportUnassigned('xlsx')}>
                        Download as Excel
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportUnassigned('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportUnassigned('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    const historyToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Strategy"
                value={historyStrategyFilter}
                onChange={(e) => setHistoryStrategyFilter(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Strategy: All</option>
                <option value="round_robin">Round Robin</option>
                <option value="load_balanced">Load Balanced</option>
                <option value="manual">Manual</option>
                <option value="intake_auto">Intake Auto</option>
            </select>

            {historyStrategyFilter && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setHistoryStrategyFilter('')}
                    className="h-10 text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 h-3.5 w-3.5" />
                    Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-10 text-xs font-medium">
                        <Download className="mr-1.5 h-3.5 w-3.5" />
                        Export
                        <ChevronDown className="ml-1 h-3 w-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs">Quick Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportHistory('csv')}>
                        Download as CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportHistory('xlsx')}>
                        Download as Excel
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExportHistory('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExportHistory('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <>
            <Head title="CRM · Lead Assignment & Capacity" />

            <div className="space-y-6">
                <FlashMessage />

                <PageHeader
                    variant="hero"
                    breadcrumbs={[
                        { label: 'CRM', href: '/crm/leads' },
                        { label: 'Leads', href: '/crm/leads' },
                        { label: 'Assignment Workbench' },
                    ]}
                    title="Lead Assignment & Capacity Workbench"
                    description="Automated intake dispatch, agent workload ceilings, and round-robin allocation engine."
                />

                {/* KPI Metrics Strip */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <Users className="size-4 text-primary" /> CRM Agents
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">{stats.total_agents}</div>
                        <div className="mt-1 text-xs text-muted-foreground">{stats.available_count} active & ready</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-emerald-600">
                            <UserCheck className="size-4" /> Available Capacity
                        </div>
                        <div className="mt-2 text-2xl font-bold text-emerald-700">{stats.available_count}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Agents accepting new leads</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-amber-600">
                            <AlertCircle className="size-4" /> Unassigned Leads
                        </div>
                        <div className="mt-2 text-2xl font-bold text-amber-700">{stats.unassigned_count}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Pending assignment queue</div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-rose-600">
                            <Sliders className="size-4" /> At Lead Limit
                        </div>
                        <div className="mt-2 text-2xl font-bold text-rose-700">{stats.at_capacity_count}</div>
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
                                    disabled={runningBatch || stats.unassigned_count === 0}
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

                {/* Table 1: Agents & Capacity */}
                <div className="space-y-3">
                    <div>
                        <h2 className="text-base font-bold text-foreground">CRM Agent Capacities & Availability</h2>
                        <p className="text-xs text-muted-foreground">
                            Toggle individual agent intake availability and set specific active lead ceilings.
                        </p>
                    </div>

                    <YajraTable
                        ajaxUrl="/crm/leads/assignment/agents/data"
                        columns={agentColumns}
                        variant="table"
                        toolbar={agentToolbar}
                        params={agentStatusFilter ? { status: agentStatusFilter } : undefined}
                        reloadKey={reloadKey}
                        onAction={onAgentAction}
                    />
                </div>

                {/* Table 2: Unassigned Leads Queue */}
                <div className="space-y-3">
                    <div className="flex items-center gap-2">
                        <AlertCircle className="size-4 text-amber-600" />
                        <div>
                            <h2 className="text-base font-bold text-foreground">
                                Unassigned Leads Queue ({stats.unassigned_count})
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Inbound prospects awaiting triage, team assignment, or round-robin dispatch.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/crm/leads/assignment/unassigned/data"
                        columns={unassignedColumns}
                        variant="table"
                        toolbar={unassignedToolbar}
                        reloadKey={reloadKey}
                        onAction={onUnassignedAction}
                    />
                </div>

                {/* Table 3: Recent Assignment History Audit */}
                <div className="space-y-3">
                    <div className="flex items-center gap-2">
                        <Clock className="size-4 text-primary" />
                        <div>
                            <h2 className="text-base font-bold text-foreground">Recent Assignment Activity</h2>
                            <p className="text-xs text-muted-foreground">
                                Immutable audit trail of lead dispatches, strategy execution, and routing history.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/crm/leads/assignment/history/data"
                        columns={historyColumns}
                        variant="table"
                        toolbar={historyToolbar}
                        params={historyStrategyFilter ? { strategy: historyStrategyFilter } : undefined}
                        reloadKey={reloadKey}
                    />
                </div>

                {/* Edit Agent Capacity Dialog */}
                <Dialog open={editingAgent !== null} onOpenChange={(open) => !open && setEditingAgent(null)}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Edit Agent Capacity Ceiling</DialogTitle>
                            <DialogDescription>
                                Set a custom maximum active leads cap for <strong className="text-foreground">{editingAgent?.name}</strong>. Leave empty to use system default ({settings.max_active_leads}).
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSaveCapacity} className="space-y-4 pt-2">
                            <div>
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Active Leads Cap</label>
                                <Input
                                    type="number"
                                    min="1"
                                    max="500"
                                    placeholder={`Default (${settings.max_active_leads})`}
                                    value={customCap}
                                    onChange={(e) => setCustomCap(e.target.value)}
                                    className="mt-1"
                                />
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0">
                                <Button type="button" variant="outline" onClick={() => setEditingAgent(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit">
                                    Save Capacity Limit
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Assign Lead Dialog */}
                <Dialog open={assigningLead !== null} onOpenChange={(open) => !open && setAssigningLead(null)}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Assign Lead to Agent</DialogTitle>
                            <DialogDescription>
                                Select an available CRM team member for <strong className="text-foreground">{assigningLead?.name}</strong>.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleQuickAssign} className="space-y-4 pt-2">
                            <div>
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Assignee</label>
                                <select
                                    value={selectedAssignee}
                                    onChange={(e) => setSelectedAssignee(e.target.value)}
                                    className="mt-1 h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                    required
                                >
                                    <option value="" disabled>Select an available agent...</option>
                                    {available_agents.map((agent) => (
                                        <option key={agent.id} value={agent.id}>
                                            {agent.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0">
                                <Button type="button" variant="outline" onClick={() => setAssigningLead(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={!selectedAssignee}>
                                    Confirm Assignment
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

LeadAssignmentIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
