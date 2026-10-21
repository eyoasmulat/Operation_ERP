import { Head } from '@inertiajs/react';
import PageHeader from './page-header';

export default function ComingSoon({ title }: { title: string }) {
    return (
        <>
            <Head title={title} />
            <PageHeader title={title} description="This module is available from the sidebar and is ready to be built out." />
            <div className="rounded-xl bg-white p-8 text-sm text-slate-600 shadow-sm ring-1 ring-slate-200">
                Content for {title} will appear here.
            </div>
        </>
    );
}
