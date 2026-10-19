import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '../../layouts/app-layout';
import type { AuthenticatedProps } from '../../types';

export default function Dashboard() {
    const { auth } = usePage<AuthenticatedProps>().props;

    return (
        <>
            <Head title="Dashboard" />
            <div className="rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                <h2 className="text-xl font-semibold text-slate-900">Welcome, {auth.user.name}</h2>
                <p className="mt-2 text-slate-600">
                    This protected dashboard is ready for future ERP modules.
                </p>
            </div>
        </>
    );
}

Dashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;