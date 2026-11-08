import { Head, Link } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { FilterSelect } from '../../../components/common/filter-select';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import StatCards from '../../../components/crm/stat-cards';
import { Button } from '../../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import AppLayout from '../../../layouts/app-layout';

type Props = {
    filters: {
        status?: string;
        type?: string;
        search?: string;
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

const columns: YajraColumn[] = [
    { data: 'campaign', title: 'Campaign', orderable: true },
    { data: 'type_channel', title: 'Type & Channel', orderable: true },
    { data: 'status', title: 'Status', orderable: true },
    { data: 'dates', title: 'Dates', orderable: true },
    { data: 'budget_spend', title: 'Spend / Budget', orderable: true },
    { data: 'attributed', title: 'Attributed', searchable: false, orderable: false, className: 'text-center' },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function CampaignsIndex({ filters, kpis, types, statuses }: Props) {
    const [status, setStatus] = useState(filters.status || '');
    const [type, setType] = useState(filters.type || '');

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (type) params.type = type;

    const hasActiveFilters = Boolean(status || type);

    function clearFilters() {
        setStatus('');
        setType('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(type ? { type } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/campaigns/export?${exportParams.toString()}`;
    }

    const statList = [
        { label: 'Total Campaigns', value: kpis.total_campaigns },
        { label: 'Active Campaigns', value: kpis.active_campaigns },
        { label: 'Planned Budget', value: `$${kpis.total_budget.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}` },
        { label: 'Actual Spend', value: `$${kpis.total_spend.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}` },
    ];

    const typeOptions = Object.entries(types).map(([value, label]) => ({ value, label }));
    const statusOptions = Object.entries(statuses).map(([value, label]) => ({ value, label }));

    const campaignToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect label="Type" value={type} onChange={setType} options={typeOptions} />
            <FilterSelect label="Status" value={status} onChange={setStatus} options={statusOptions} />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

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

            <YajraTable
                ajaxUrl="/crm/campaigns/data"
                columns={columns}
                order={[[0, 'desc']]}
                params={params}
                toolbar={campaignToolbar}
                variant="table"
                itemsLabel="campaigns"
                searchPlaceholder="Search campaigns by name, number, code, channel..."
                emptyMessage="No campaigns found."
            />
        </div>
    );
}

CampaignsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
