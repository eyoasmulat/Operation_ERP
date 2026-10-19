import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import CustomerForm from '../../../components/crm/customer-form';
import AppLayout from '../../../layouts/app-layout';
import type { CustomerFormData, Option } from '../../../types/crm';

type Props = {
    customer: CustomerFormData & { id: number; customer_number: string };
    contacts: Option[];
};

export default function CustomersEdit({ customer, contacts }: Props) {
    const { id, customer_number, ...initial } = customer;

    return (
        <>
            <Head title={`Edit ${customer_number}`} />
            <PageHeader title={`Edit ${customer_number}`} />
            <CustomerForm
                initial={initial}
                contacts={contacts}
                method="put"
                url={`/customers/${id}`}
                submitLabel="Save changes"
                cancelHref={`/customers/${id}`}
                organizationLocked
            />
        </>
    );
}

CustomersEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
