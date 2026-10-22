import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: { stage: number | null; status: string };
};

const columns: YajraColumn[] = [
    { data: 'number', title: 'Number' },
    { data: 'name', title: 'Name' },
    { data: 'stage', title: 'Stage', searchable: false },
    { data: 'amount', title: 'Amount', searchable: false },
    { data: 'customer', title: 'Customer', searchable: false },
];

export default function OpportunitiesIndex() {
    const { filters } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Opportunities" />
            <PageHeader
                title="Opportunities"
                description="Deals moving through the sales pipeline."
                actions={
                    <ButtonLink href="/crm/opportunities/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New opportunity
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <YajraTable
                ajaxUrl="/crm/opportunities/data"
                columns={columns}
                order={null}
                params={{
                    stage: filters.stage === null ? '' : String(filters.stage),
                    status: filters.status,
                }}
                emptyMessage="No opportunities yet."
                searchPlaceholder="Search by number or name"
            />
        </>
    );
}

OpportunitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
