import { Head, Link, usePage } from '@inertiajs/react';
import { BarChart3, CheckCircle2, Download, FileSpreadsheet, Plus, ShieldCheck } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';

type StageOption = { key: string; label: string };
type LookupOption = { id: number; name?: string; label?: string };
type UserOption = { id: number; name: string };

type PageProps = {
    filters: {
        onboarding_stage: string;
        kyc_status: string;
        school_type_id: string;
        sales_owner_id: string;
        implementation_owner_id: string;
        overdue_only: string;
    };
    stats: Stat[];
    stages: StageOption[];
    kycStatuses: StageOption[];
    schoolTypes: LookupOption[];
    users: UserOption[];
};

const columns: YajraColumn[] = [
    { data: 'school', title: 'School' },
    { data: 'type', title: 'School Type', searchable: false, orderable: false },
    { data: 'stage', title: 'Onboarding Stage', searchable: false },
    { data: 'kyc_status', title: 'KYC Status', searchable: false },
    { data: 'sizing', title: 'Students & Branches', searchable: false },
    { data: 'bank_partner', title: 'Bank Branch & District', searchable: false, orderable: false },
    { data: 'owners', title: 'Sales & Implementation', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function SchoolsIndex() {
    const { filters, stats = [], stages = [], kycStatuses = [], schoolTypes = [], users = [] } = usePage<PageProps>().props;

    const [values, setValues] = useState<Record<string, string>>({
        onboarding_stage: filters?.onboarding_stage ?? '',
        kyc_status: filters?.kyc_status ?? '',
        school_type_id: filters?.school_type_id ?? '',
        sales_owner_id: filters?.sales_owner_id ?? '',
        implementation_owner_id: filters?.implementation_owner_id ?? '',
        overdue_only: filters?.overdue_only ?? '',
    });
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);

    const hasActiveFilters = Boolean(
        values.onboarding_stage ||
        values.kyc_status ||
        values.school_type_id ||
        values.sales_owner_id ||
        values.implementation_owner_id ||
        values.overdue_only,
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            onboarding_stage: '',
            kyc_status: '',
            school_type_id: '',
            sales_owner_id: '',
            implementation_owner_id: '',
            overdue_only: '',
        });

        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport() {
        const currentSearch = tableHandle?.search() || '';
        const params = new URLSearchParams({
            ...(values.onboarding_stage ? { onboarding_stage: values.onboarding_stage } : {}),
            ...(values.kyc_status ? { kyc_status: values.kyc_status } : {}),
            ...(values.school_type_id ? { school_type_id: values.school_type_id } : {}),
            ...(values.sales_owner_id ? { sales_owner_id: values.sales_owner_id } : {}),
            ...(values.implementation_owner_id ? { implementation_owner_id: values.implementation_owner_id } : {}),
            ...(values.overdue_only ? { overdue_only: values.overdue_only } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/schools/export?${params.toString()}`;
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Onboarding Stage"
                value={values.onboarding_stage}
                onChange={(e) => handleFilterChange('onboarding_stage', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Stage: All ({stages.length} Stages)</option>
                {stages.map((s) => (
                    <option key={s.key} value={s.key}>
                        Stage: {s.label}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by KYC Status"
                value={values.kyc_status}
                onChange={(e) => handleFilterChange('kyc_status', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">KYC: All</option>
                {kycStatuses.map((k) => (
                    <option key={k.key} value={k.key}>
                        KYC: {k.label}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by School Type"
                value={values.school_type_id}
                onChange={(e) => handleFilterChange('school_type_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {schoolTypes.map((t) => (
                    <option key={t.id} value={String(t.id)}>
                        Type: {t.label ?? t.name}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by Sales Owner"
                value={values.sales_owner_id}
                onChange={(e) => handleFilterChange('sales_owner_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Sales Owner: All</option>
                {users.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                        Sales: {u.name}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by Implementation Owner"
                value={values.implementation_owner_id}
                onChange={(e) => handleFilterChange('implementation_owner_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Impl. Owner: All</option>
                {users.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                        Impl: {u.name}
                    </option>
                ))}
            </select>

            <button
                type="button"
                onClick={() => handleFilterChange('overdue_only', values.overdue_only === '1' ? '' : '1')}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                    values.overdue_only === '1'
                        ? 'border-red-300 bg-red-50 text-red-700'
                        : 'border-input bg-(--ait-card-header-well) text-foreground hover:bg-muted'
                }`}
            >
                {values.overdue_only === '1' ? 'Showing Overdue Only' : 'Overdue Only'}
            </button>

            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Clear filters
                </button>
            )}

            <button
                type="button"
                onClick={handleExport}
                className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
            >
                <Download className="size-3.5" />
                <span>Export CSV</span>
            </button>
        </div>
    );

    return (
        <>
            <Head title="Schools · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM', href: '/crm/leads' }, { label: 'Schools' }]}
                title="Schools & Onboarding"
                description="School onboarding pipeline, KYC verification, multi-campus branches, bank/district partner hierarchy, and 8-stage implementation checklists."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink href="/crm/schools/dashboard" variant="outline">
                            <BarChart3 className="size-4" />
                            Executive Dashboard
                        </ButtonLink>
                        <ButtonLink href="/crm/schools/kyc" variant="outline">
                            <ShieldCheck className="size-4" />
                            KYC Queue
                        </ButtonLink>
                        <ButtonLink href="/crm/schools/types" variant="outline">
                            <FileSpreadsheet className="size-4" />
                            School Types
                        </ButtonLink>
                        <ButtonLink href="/crm/schools/create">
                            <Plus className="size-4" />
                            New School
                        </ButtonLink>
                    </div>
                }
            />
            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/schools/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                onReady={setTableHandle}
                toolbar={toolbar}
                searchPlaceholder="Search by school name, code, number, bank branch, or district..."
                emptyMessage="No schools registered yet. Click New School to start onboarding."
            />
        </>
    );
}

SchoolsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
