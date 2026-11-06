import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search, Megaphone, Target, ArrowRight } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import StatCards from '../../../components/crm/stat-cards';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type CampaignRow = {
    id: number;
    number: string;
    name: string;
    code: string | null;
    type: string;
    channel: string | null;
    status: string;
    currency: string;
    planned_budget: string | number;
    actual_spend: string | number;
    start_date: string | null;
    end_date: string | null;
    leads_count?: number;
    opportunities_count?: number;
    owner?: { id: number; name: string };
    assigned_to?: { id: number; name: string };
    target_segment?: { id: number; name: string };
};

type Props = {
    campaigns: {
        data: CampaignRow[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: {
        status: string;
        type: string;
        search: string;
    };
    kpis: {
        total_campaigns: number;
        active_campaigns: number;
        total_budget: number;
        total_spend: number;
    };
    types: Record<string, string>;
    statuses: Record<string, string>;
};

const statusTone: Record<string, string> = {
    draft: 'bg-[#EEF3FA] text-[#5B6B86] border-[#D5DEEC]',
    planned: 'bg-[#E8F1FF] text-[#003F94] border-[#C9DAF4]',
    active: 'bg-[#ECFDF3] text-[#067647] border-[#ABEFC6]',
    paused: 'bg-[#FFF1CF] text-[#6B4200] border-[#FDE68A]',
    completed: 'bg-[#EBF5FF] text-[#1E40AF] border-[#BFDBFE]',
    cancelled: 'bg-[#FEF3F2] text-[#B42318] border-[#FECDCA]',
};

export default function CampaignsIndex({ campaigns, filters, kpis, types, statuses }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');
    const [type, setType] = useState(filters.type || '');

    function handleFilter() {
        router.get(
            '/crm/campaigns',
            {
                search: search || undefined,
                status: status || undefined,
                type: type || undefined,
            },
            { preserveState: true }
        );
    }

    const statList = [
        { label: 'Total Campaigns', value: kpis.total_campaigns },
        { label: 'Active Campaigns', value: kpis.active_campaigns },
        { label: 'Planned Budget', value: `$${kpis.total_budget.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}` },
        { label: 'Actual Spend', value: `$${kpis.total_spend.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}` },
    ];

    return (
        <div className="w-full space-y-6">
            <Head title="Marketing Campaigns" />

            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Campaigns' }]}
                title="Marketing Campaigns"
                description="Coordinate multi-channel campaigns, track spend vs budget, and analyze attribution touches."
                actions={
                    <Button asChild className="rounded-xl bg-white text-[#003F94] font-semibold hover:bg-white/90 shadow-xs">
                        <Link href="/crm/campaigns/create">
                            <Plus className="mr-1.5 size-4" />
                            New Campaign
                        </Link>
                    </Button>
                }
            />

            <ModuleSubnav module="campaigns" className="lg:hidden" />

            <FlashMessage />

            <StatCards stats={statList} />

            {/* Filter Command Well */}
            <div className="rounded-2xl border border-[#BED6F7] bg-[#E5EFFD] p-4 shadow-xs">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="relative">
                        <Search className="absolute left-3 top-2.5 size-4 text-[#5B6B86]" />
                        <Input
                            placeholder="Search name, code, channel..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && handleFilter()}
                            className="h-10 pl-9 rounded-xl border-[#BED6F7] bg-white text-sm"
                        />
                    </div>

                    <select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        className="h-10 rounded-xl border border-[#BED6F7] bg-white px-3 text-sm text-[#0A1F44] outline-none"
                    >
                        <option value="">All Statuses</option>
                        {Object.entries(statuses).map(([val, label]) => (
                            <option key={val} value={val}>
                                {label}
                            </option>
                        ))}
                    </select>

                    <select
                        value={type}
                        onChange={(e) => setType(e.target.value)}
                        className="h-10 rounded-xl border border-[#BED6F7] bg-white px-3 text-sm text-[#0A1F44] outline-none"
                    >
                        <option value="">All Types</option>
                        {Object.entries(types).map(([val, label]) => (
                            <option key={val} value={val}>
                                {label}
                            </option>
                        ))}
                    </select>

                    <div className="flex gap-2">
                        <Button
                            type="button"
                            onClick={handleFilter}
                            className="h-10 flex-1 rounded-xl bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-white font-semibold"
                        >
                            Filter
                        </Button>
                        {(search || status || type) && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setSearch('');
                                    setStatus('');
                                    setType('');
                                    router.get('/crm/campaigns');
                                }}
                                className="h-10 rounded-xl border-[#BED6F7] bg-white text-[#0A1F44]"
                            >
                                Reset
                            </Button>
                        )}
                    </div>
                </div>
            </div>

            {/* Campaigns Table */}
            <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[50rem] border-collapse text-left text-sm">
                        <thead className="border-b-2 border-[#0057C6]/25 bg-[#F3F8FE] text-left text-[11px] font-bold tracking-[0.06em] text-[#0A1F44] uppercase">
                            <tr>
                                <th className="px-5 py-3.5">Campaign</th>
                                <th className="px-4 py-3.5">Type & Channel</th>
                                <th className="px-4 py-3.5">Status</th>
                                <th className="px-4 py-3.5">Dates</th>
                                <th className="px-4 py-3.5">Spend / Budget</th>
                                <th className="px-4 py-3.5 text-center">Attributed</th>
                                <th className="px-5 py-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {campaigns.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-6 py-12 text-center text-muted-foreground">
                                        No campaigns found matching the current filters.
                                    </td>
                                </tr>
                            ) : (
                                campaigns.data.map((c) => {
                                    const spend = Number(c.actual_spend) || 0;
                                    const budget = Number(c.planned_budget) || 0;

                                    return (
                                        <tr key={c.id} className="hover:bg-[#F7FAFF] transition-colors">
                                            <td className="px-5 py-4">
                                                <div className="flex flex-col">
                                                    <Link
                                                        href={`/crm/campaigns/${c.id}`}
                                                        className="font-bold text-[#0A1F44] hover:text-[#0057C6] transition-colors"
                                                    >
                                                        {c.name}
                                                    </Link>
                                                    <span className="font-mono text-xs text-muted-foreground">
                                                        {c.number} {c.code ? `• ${c.code}` : ''}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-foreground">
                                                        {types[c.type] ?? c.type}
                                                    </span>
                                                    {c.channel && (
                                                        <span className="text-xs text-muted-foreground">
                                                            {c.channel}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <span
                                                    className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${
                                                        statusTone[c.status] || 'bg-secondary text-secondary-foreground border-border'
                                                    }`}
                                                >
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                    {statuses[c.status] ?? c.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 text-xs text-muted-foreground">
                                                {c.start_date ? (
                                                    <span>
                                                        {c.start_date} {c.end_date ? `to ${c.end_date}` : ''}
                                                    </span>
                                                ) : (
                                                    <span>Open dates</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="flex flex-col">
                                                    <span className="font-semibold text-foreground">
                                                        ${spend.toLocaleString()} {c.currency}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        Budget: ${budget.toLocaleString()}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-4 text-center">
                                                <div className="inline-flex items-center gap-2 text-xs">
                                                    <span className="rounded-md bg-[#E2EEFD] px-2 py-0.5 font-semibold text-[#0057C6]">
                                                        {c.leads_count ?? 0} leads
                                                    </span>
                                                    <span className="rounded-md bg-[#EDF4FE] px-2 py-0.5 text-[#0A1F44]">
                                                        {c.opportunities_count ?? 0} opps
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-5 py-4 text-right">
                                                <Button asChild variant="ghost" size="sm" className="rounded-lg text-[#0057C6] hover:bg-[#EEF4FB]">
                                                    <Link href={`/crm/campaigns/${c.id}`}>
                                                        View <ArrowRight className="ml-1 size-3.5" />
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {campaigns.last_page > 1 && (
                    <div className="flex items-center justify-between border-t border-border px-6 py-3 bg-[#F8FAFD]">
                        <span className="text-xs text-muted-foreground">
                            Showing page {campaigns.current_page} of {campaigns.last_page} ({campaigns.total} total)
                        </span>
                        <div className="flex gap-1">
                            {campaigns.links.map((link, idx) => (
                                <Link
                                    key={idx}
                                    href={link.url || '#'}
                                    preserveScroll
                                    className={`px-3 py-1 text-xs rounded-lg border transition ${
                                        link.active
                                            ? 'bg-primary text-white border-primary font-bold'
                                            : !link.url
                                            ? 'opacity-40 pointer-events-none border-transparent text-muted-foreground'
                                            : 'bg-white hover:bg-muted text-foreground border-border'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

CampaignsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
