import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import ButtonLink from '../../../components/ui/button-link';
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

    const toolbar = (
        <div className="flex flex-wrap items-center gap-1.5">
            {tabs.map((tab) => (
                <button
                    key={tab.key}
                    type="button"
                    onClick={() => setStatusFilter(tab.key)}
                    className={`h-9 rounded-[10px] px-3.5 text-xs font-bold transition-all ${
                        statusFilter === tab.key
                            ? 'border border-[#BED6F7] bg-(--ait-card-header-well) text-primary shadow-2xs'
                            : 'border border-transparent text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    {tab.label}
                </button>
            ))}
        </div>
    );

    return (
        <>
            <Head title="School KYC Queue · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'KYC Queue' },
                ]}
                title="School KYC Sent & Received Queue"
                description="Track KYC intake links sent to schools, review submitted multi-campus branch and student enrollment forms, and verify KYC."
                actions={
                    <ButtonLink href="/crm/schools/create">
                        <Plus className="size-4" />
                        New School
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/schools/kyc/data"
                columns={columns}
                params={{ kyc_status: statusFilter }}
                toolbar={toolbar}
                searchPlaceholder="Search KYC queue by school name, code, or bank branch..."
                emptyMessage="No schools match this KYC filter."
            />
        </>
    );
}

SchoolKycQueuePage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
