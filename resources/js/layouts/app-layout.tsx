import { Link, usePage } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import Logo from '../components/brand/logo';
import type { SharedProps } from '../types';

type NavItem = {
    href: string;
    label: string;
    icon: ReactNode;
    show: boolean;
    match?: (path: string) => boolean;
};

function IconHome() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z" strokeLinejoin="round" />
        </svg>
    );
}

function IconPeople() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" strokeLinecap="round" />
            <circle cx="9" cy="7" r="4" />
            <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" strokeLinecap="round" />
        </svg>
    );
}

function IconBuilding() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M3 21h18M5 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16M13 21V9a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v12" strokeLinejoin="round" />
            <path d="M9 8h.01M9 12h.01M9 16h.01" strokeLinecap="round" />
        </svg>
    );
}

function IconUser() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <circle cx="12" cy="8" r="4" />
            <path d="M4 21a8 8 0 0 1 16 0" strokeLinecap="round" />
        </svg>
    );
}

function IconShield() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6l-8-3Z" strokeLinejoin="round" />
        </svg>
    );
}

function IconPipeline() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M4 6h16M4 12h10M4 18h7" strokeLinecap="round" />
        </svg>
    );
}

function IconCalendar() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <rect x="3" y="4" width="18" height="18" rx="2" />
            <path d="M16 2v6M8 2v6M3 10h18" strokeLinecap="round" />
        </svg>
    );
}

function IconClock() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 6v6l4 2" strokeLinecap="round" />
        </svg>
    );
}

function IconFolder() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" strokeLinejoin="round" />
        </svg>
    );
}

function IconChecklist() {
    return (
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="m4 6 1.5 1.5L8 5M4 13l1.5 1.5L8 12M4 20l1.5 1.5L8 19M12 6h8M12 13h8M12 20h8" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

function IconMenu() {
    return (
        <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M4 6h16M4 12h16M4 18h16" strokeLinecap="round" />
        </svg>
    );
}

function IconClose() {
    return (
        <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M6 6l12 12M18 6 6 18" strokeLinecap="round" />
        </svg>
    );
}

function IconBell() {
    return (
        <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" strokeLinejoin="round" />
            <path d="M10 21a2 2 0 0 0 4 0" strokeLinecap="round" />
        </svg>
    );
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function NavLink({ item, path, onNavigate }: { item: NavItem; path: string; onNavigate?: () => void }) {
    const active = item.match ? item.match(path) : path === item.href || path.startsWith(`${item.href}/`);

    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            className={`flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition ${
                active ? 'bg-brand-navy-soft text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white'
            }`}
            aria-current={active ? 'page' : undefined}
        >
            <span className={active ? 'text-brand-teal-hover' : 'text-slate-400'}>{item.icon}</span>
            {item.label}
        </Link>
    );
}

function SidebarNav({ path, onNavigate }: { path: string; onNavigate?: () => void }) {
    const { auth } = usePage<SharedProps>().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const primary: NavItem[] = [
        { href: '/dashboard', label: 'Dashboard', icon: <IconHome />, show: true, match: (p) => p === '/dashboard' },
        { href: '/employees', label: 'Employees', icon: <IconPeople />, show: can('employees.view') },
        {
            href: '/me/employee',
            label: 'My profile',
            icon: <IconUser />,
            show: auth.employee_id != null,
            match: (p) => p === '/me/employee' || (!can('employees.view') && p === `/employees/${auth.employee_id}`),
        },
        {
            href: '/organization/units',
            label: 'Organizational Units',
            icon: <IconBuilding />,
            show: can('organizational_units.view'),
        },
    ];

    const hr: NavItem[] = [
        { href: '/leave', label: 'Leave', icon: <IconCalendar />, show: true },
        { href: '/attendance', label: 'Attendance', icon: <IconClock />, show: true },
        {
            href: '/employees/lifecycle-templates',
            label: 'Lifecycle checklists',
            icon: <IconChecklist />,
            show: can('employees.manage_lifecycle_templates'),
        },
    ];

    
const crm: NavItem[] = [
    { href: '/crm/leads', label: 'Leads', icon: <IconPipeline />, show: true },
    { href: '/crm/organizations', label: 'Organizations', icon: <IconBuilding />, show: true },
    { href: '/crm/contacts', label: 'Contacts', icon: <IconPeople />, show: true },
    { href: '/crm/customers', label: 'Customers', icon: <IconBuilding />, show: true },
    { href: '/crm/opportunities', label: 'Opportunities', icon: <IconPipeline />, show: true },
    { href: '/crm/activities', label: 'Activities', icon: <IconCalendar />, show: true },
    { href: '/crm/tickets', label: 'Tickets', icon: <IconPeople />, show: true },
    { href: '/crm/settings/custom-fields', label: 'Custom fields', icon: <IconShield />, show: true },
];


    // Operations Management groups Project Management and the submodules that follow it
    // (Tickets, Weekly Planning, Meetings); each joins this list when built.
    const operations: NavItem[] = [
        { href: '/projects', label: 'Project Management', icon: <IconFolder />, show: can('projects.view') },
        { href: '/tasks', label: 'Task & Deadline Management', icon: <IconChecklist />, show: can('tasks.view') },
        {
            href: '/tickets',
            label: 'Tickets, Issues & Risks',
            icon: <IconChecklist />,
            show: can('tickets.view'),
        },
        {
            href: '/weekly-plans',
            label: 'Weekly Planning',
            icon: <IconChecklist />,
            show: can('weekly_plans.view'),
        },
        {
            href: '/meetings',
            label: 'Meetings',
            icon: <IconChecklist />,
            show: can('meetings.view'),
        },
    ];

    const access: NavItem[] = [
        { href: '/accounts', label: 'User Accounts', icon: <IconUser />, show: can('accounts.view') },
        {
            href: '/access/users',
            label: 'User access',
            icon: <IconUser />,
            show: can('roles.assign') || can('access_grants.view') || can('access_grants.manage'),
        },
        { href: '/access/roles', label: 'Roles & Permissions', icon: <IconShield />, show: can('roles.view') },
        {
            href: '/access/cross-unit',
            label: 'Cross-department',
            icon: <IconShield />,
            show: can('access_sharing.manage'),
        },
    ];

    return (
        <nav className="flex flex-1 flex-col gap-6 overflow-y-auto px-3 py-6" aria-label="Main">
            <div className="space-y-1">
                {primary
                    .filter((item) => item.show)
                    .map((item) => (
                        <NavLink key={item.href} item={item} path={path} onNavigate={onNavigate} />
                    ))}
            </div>

            <div>
                <p className="mb-2 px-3 text-[11px] font-semibold tracking-[0.14em] text-slate-500">HR</p>
                <div className="space-y-1">
                    {hr
                        .filter((item) => item.show)
                        .map((item) => (
                            <NavLink key={item.href} item={item} path={path} onNavigate={onNavigate} />
                        ))}
                </div>
            </div>

            <div>
                <p className="mb-2 px-3 text-[11px] font-semibold tracking-[0.14em] text-slate-500">CRM</p>
                <div className="space-y-1">
                    {crm
                        .filter((item) => item.show)
                        .map((item) => (
                            <NavLink key={item.href} item={item} path={path} onNavigate={onNavigate} />
                        ))}
                </div>
            </div>

            {operations.some((item) => item.show) && (
                <div>
                    <p className="mb-2 px-3 text-[11px] font-semibold tracking-[0.14em] text-slate-500">OPERATIONS MANAGEMENT</p>
                    <div className="space-y-1">
                        {operations
                            .filter((item) => item.show)
                            .map((item) => (
                                <NavLink key={item.href} item={item} path={path} onNavigate={onNavigate} />
                            ))}
                    </div>
                </div>
            )}

            {access.some((item) => item.show) && (
                <div>
                    <p className="mb-2 px-3 text-[11px] font-semibold tracking-[0.14em] text-slate-500">ACCESS</p>
                    <div className="space-y-1">
                        {access
                            .filter((item) => item.show)
                            .map((item) => (
                                <NavLink key={item.href} item={item} path={path} onNavigate={onNavigate} />
                            ))}
                    </div>
                </div>
            )}
        </nav>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const path = page.url.split('?')[0] ?? '';
    const [mobileOpen, setMobileOpen] = useState(false);
    const user = auth.user;

    return (
        <div className="min-h-screen bg-brand-surface">
            {mobileOpen && (
                <button
                    type="button"
                    className="fixed inset-0 z-40 bg-brand-navy/40 lg:hidden"
                    aria-label="Close navigation"
                    onClick={() => setMobileOpen(false)}
                />
            )}

            <aside
                className={`fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-gradient-to-b from-[#00147E] to-[#0057C6] transition-transform duration-200 lg:translate-x-0 ${
                    mobileOpen ? 'translate-x-0' : '-translate-x-full'
                }`}
            >
                <div className="flex h-16 items-center justify-between px-5">
                    <Link href="/dashboard" onClick={() => setMobileOpen(false)}>
                        <Logo />
                    </Link>
                    <button
                        type="button"
                        className="rounded-lg p-1.5 text-slate-300 hover:bg-white/5 hover:text-white lg:hidden"
                        onClick={() => setMobileOpen(false)}
                        aria-label="Close menu"
                    >
                        <IconClose />
                    </button>
                </div>

                <SidebarNav path={path} onNavigate={() => setMobileOpen(false)} />
            </aside>

            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur">
                    <div className="flex h-16 items-center gap-4 px-4 sm:px-6">
                        <button
                            type="button"
                            className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Open menu"
                        >
                            <IconMenu />
                        </button>

                       

                        <div className="ml-auto flex items-center gap-3">
                            <button
                                type="button"
                                className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                aria-label="Notifications"
                            >
                                <IconBell />
                            </button>

                            {user && (
                                <div className="flex items-center gap-3 border-l border-slate-200 pl-3">
                                    <div className="hidden text-right sm:block">
                                        <p className="text-sm font-medium text-slate-900">{user.name}</p>
                                        <p className="text-xs text-slate-500">{user.email}</p>
                                    </div>
                                    <span className="inline-flex size-9 items-center justify-center rounded-full bg-brand-navy text-xs font-semibold text-white">
                                        {initials(user.name)}
                                    </span>
                                    <Link href="/profile" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                        Profile
                                    </Link>
                                    <Link
                                        as="button"
                                        method="post"
                                        href="/logout"
                                        className="text-sm font-medium text-brand-teal hover:text-brand-teal-hover"
                                    >
                                        Log out
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </header>

                <main className="px-4 py-6 sm:px-6 lg:px-8">{children}</main>
                <footer className="border-t border-slate-200 bg-white px-4 py-4 sm:px-6 lg:px-8">
                    <p className="text-center text-sm text-slate-500">Powered by AIT Technology</p>
                </footer>
            </div>
        </div>
    );
}
