import { Head, Link, usePage } from '@inertiajs/react';

type DashboardPageProps = {
    auth: {
        user: {
            name: string;
            email: string;
        };
    };
};

export default function Dashboard() {
    const { auth } = usePage<DashboardPageProps>().props;

    return (
        <>
            <Head title="Dashboard" />
            <main className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                        <div>
                            <h1 className="text-lg font-semibold text-slate-900">ERP Dashboard</h1>
                            <p className="text-sm text-slate-500">Authentication foundation</p>
                        </div>
                        <div className="flex items-center gap-4">
                            <span className="text-sm text-slate-600">{auth.user.name}</span>
                            <Link
                                as="button"
                                method="post"
                                href="/logout"
                                className="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                            >
                                Log out
                            </Link>
                        </div>
                    </div>
                </header>
                <section className="mx-auto max-w-6xl px-6 py-12">
                    <div className="rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                        <h2 className="text-xl font-semibold text-slate-900">Welcome, {auth.user.name}</h2>
                        <p className="mt-2 text-slate-600">
                            This protected dashboard is ready for future ERP modules.
                        </p>
                    </div>
                </section>
            </main>
        </>
    );
}
