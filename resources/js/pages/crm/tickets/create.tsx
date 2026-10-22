import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import TicketForm from '../../../components/crm/ticket-form';
import AppLayout from '../../../layouts/app-layout';
import type { Option, TicketFormData } from '../../../types/crm';

type Props = {
    customers: { id: number; label: string }[];
    users: Option[];
    preselectedCustomerId?: number | null;
};

export default function TicketsCreate({ customers, users, preselectedCustomerId = null }: Props) {
    const initial: TicketFormData = {
        customer_id: preselectedCustomerId ? String(preselectedCustomerId) : '',
        subject: '',
        body: '',
        priority: 'medium',
        assigned_to_id: '',
    };

    return (
        <>
            <Head title="New ticket" />
            <PageHeader title="New ticket" />
            <TicketForm
                initial={initial}
                customers={customers}
                users={users}
                url="/crm/tickets"
                submitLabel="Create ticket"
                cancelHref="/crm/tickets"
            />
        </>
    );
}

TicketsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
