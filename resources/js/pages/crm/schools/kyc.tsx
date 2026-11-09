import { Head, usePage } from '@inertiajs/react';
import { Plus, Search, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import ButtonLink from '../../../components/ui/button-link';
import useDebouncedValue from '../../../hooks/use-debounced-value';
import AppLayout from '../../../layouts/app-layout';

type Props = {
    filters: { kyc_status: string };
    stats: Stat[];
};

const columns: YajraColumn[] = [
    { data: 'school', title: 'School' },
    { data: 'kyc_status', title: 'KYC Status', searchable: false },
    { data: 'branches', title: 'Campuses & Students', searchable: false, orderable: false },
    { data: 'bank_district', title: 'Bank Branch & District', searchable: false, orderable: false },
    { data: 'timestamps', title: 'Timeline', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

const tabs = [
    { key: '', label: 'All Schools' },
    { key: 'sent', label: 'KYC Sent' },
    { key: 'received', label: 'KYC Received (Awaiting Verification)' },
    { key: 'verified', label: 'Verified' },
    { key: 'not_sent', label: 'Not Sent' },
];

export default function SchoolKycQueuePage() {
    const { filters, stats = [] } = usePage<Props>().props;
    const [statusFilter, setStatusFilter] = useState(filters?.kyc_status ?? '');
    const [searchTerm, setSearchTerm] = useState('');
    const debouncedSearch = useDebouncedValue(searchTerm, 300);

    return (
        <>
            <Head title="School KYC & Verification Queue · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'KYC & Verification' },
                ]}
                title="School KYC Intake & Document Verification Queue"
                description="Review submitted KYC intake forms, multi-campus branch profiles, bank partner links, and verify onboarding compliance."
                actions={
                    <ButtonLink href="/crm/schools/create">
                        <Plus className="size-4" />
                        New School
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <StatCards stats={stats} />

            {/* Filter & Search Bar Card (Strict AIT Brand Palette) */}
            <div className="mb-4 rounded-2xl border border-border bg-card p-3.5 shadow-2xs">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    {/* Integrated Search Input */}
                    <div className="relative min-w-[260px] flex-1">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Search KYC queue by school name, code, or bank branch..."
                            className="h-9 w-full rounded-xl border border-input bg-background pl-9 pr-8 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        {searchTerm && (
                            <button
                                type="button"
                                onClick={() => setSearchTerm('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                aria-label="Clear search"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </div>

                    {/* KYC Status Filter Tabs (AIT Brand Palette) */}
                    <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-border bg-muted/40 p-1">
                        {tabs.map((tab) => {
                            const active = statusFilter === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() => setStatusFilter(tab.key)}
                                    className={`rounded-lg px-3 py-1 text-xs font-semibold transition-all ${active
                                        ? 'bg-primary text-primary-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:bg-card hover:text-foreground'
                                        }`}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>

            <YajraTable
                variant="table"
                ajaxUrl="/crm/schools/kyc/data"
                columns={columns}
                params={{ kyc_status: statusFilter }}
                search={debouncedSearch}
                controls="paging"
                emptyMessage="No schools match this KYC filter."
            />
        </>
    );
}

SchoolKycQueuePage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
