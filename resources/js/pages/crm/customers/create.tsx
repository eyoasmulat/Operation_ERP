import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import CustomerForm from '../../../components/crm/customer-form';
import AppLayout from '../../../layouts/app-layout';
import type { CustomerFormData, Option } from '../../../types/crm';

const initial: CustomerFormData = { organization_name: '', primary_contact_id: '', notes: '' };

export default function CustomersCreate({ contacts }: { contacts: Option[] }) {
    return (
        <>
            <Head title="New customer" />
            <PageHeader title="New customer" />
            <CustomerForm
                initial={initial}
                contacts={contacts}
                method="post"
                url="/customers"
                submitLabel="Create customer"
                cancelHref="/customers"
            />
        </>
    );
}

CustomersCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
