import { Head, Link, usePage } from '@inertiajs/react';

type DashboardPageProps = {
    auth: {
        user: {
            name: string;
            email: string;
        };
        // Names only, used to hide menu items. The server re-checks every request.
        permissions: string[];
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
                            {auth.permissions.includes('accounts.view') && (
                                <Link href="/accounts" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    Accounts
                                </Link>
                            )}
                            {auth.permissions.includes('employees.view') && (
                                <Link href="/employees" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    Employees
                                </Link>
                            )}
                            {auth.permissions.includes('organizational_units.view') && (
                                <Link href="/organization/units" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    Organization
                                </Link>
                            )}
                            {auth.permissions.includes('roles.view') && (
                                <Link href="/access/roles" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    Roles
                                </Link>
                            )}
                            {(auth.permissions.includes('roles.assign') ||
                                auth.permissions.includes('access_grants.view') ||
                                auth.permissions.includes('access_grants.manage')) && (
                                <Link href="/access/users" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    User access
                                </Link>
                            )}
                            {auth.permissions.includes('access_sharing.manage') && (
                                <Link href="/access/cross-unit" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                    Cross-department
                                </Link>
                            )}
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
