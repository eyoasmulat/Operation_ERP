import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AuditLogTable, { type AuditEntry } from '@/components/audit/audit-log-table';
import PageHeader from '@/components/common/page-header';
import Pagination from '@/components/common/pagination';
import AppLayout from '@/layouts/app-layout';
import type { Paginated } from '@/types/crm';

type Props = {
    record: { type: string; id: number; label: string };
    logs: Paginated<AuditEntry>;
};

export default function AuditRecordHistory({ record, logs }: Props) {
    return (
        <>
            <Head title={`History: ${record.label}`} />
            <PageHeader title={`Activity history: ${record.label}`} description="Every recorded change to this record, newest first." />

            <Link href="/audit-logs" className="mb-4 inline-block text-sm text-sky-700 hover:underline">
                ← All audit logs
            </Link>

            <AuditLogTable entries={logs.data} showRecordLink={false} />
            <Pagination links={logs.links} from={logs.from} to={logs.to} total={logs.total} />
        </>
    );
}

AuditRecordHistory.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
