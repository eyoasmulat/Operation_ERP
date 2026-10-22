import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: { status: string; type: string };
};

const columns: YajraColumn[] = [
    { data: 'number', title: 'Number' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'subject', title: 'Subject' },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'due_at', title: 'Due', searchable: false },
];

export default function ActivitiesIndex() {
    const { filters } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Activities" />
            <PageHeader
                title="Activities"
                description="Calls, meetings, tasks and follow-ups."
                actions={
                    <ButtonLink href="/crm/activities/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New activity
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <YajraTable
                ajaxUrl="/crm/activities/data"
                columns={columns}
                order={[4, 'asc']}
                params={{ status: filters.status, type: filters.type }}
                emptyMessage="No activities yet."
                searchPlaceholder="Search by number or subject"
            />
        </>
    );
}

ActivitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
