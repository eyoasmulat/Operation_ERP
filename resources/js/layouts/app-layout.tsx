
import { Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    Bell,
    Briefcase,
    Building2,
    BarChart3,
    CalendarDays,
    CalendarRange,
    ChevronsUpDown,
     ChevronDown,
    ClipboardList,
    Clock,
    FileText,
    FolderKanban,
    KeyRound,
    LayoutDashboard,
    ListChecks,
    ListOrdered,
    LogOut,
    Menu,
    Package,
    Settings,
    MessageSquare,
    Share2,
    ShieldCheck,
    Target,
    Ticket,
    UserCircle,
    UserCog,
    Users,
    Video,
    Workflow,
    X,
    type LucideIcon,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';
import Logo from '@/components/brand/logo';
import { Avatar, AvatarFallback } from '@/components/shadcn/avatar';
import { Button } from '@/components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import NotificationBell from '@/components/layout/notification-bell';
import { cn } from '@/lib/utils';
import type { SharedProps } from '../types';

type NavItem = {
    href: string;
    label: string;
    icon: LucideIcon;
    show: boolean;
    match?: (path: string) => boolean;
};

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function NavLink({
    item,
    path,
    onNavigate,
}: {
    item: NavItem;
    path: string;
    onNavigate?: () => void;
}) {
    const active = item.match
        ? item.match(path)
        : path === item.href || path.startsWith(`${item.href}/`);

    const Icon = item.icon;

    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'flex h-10 items-center gap-3 rounded-[10px] px-2.5 text-sm font-medium transition-colors',
                active
                    ? 'bg-secondary font-semibold text-primary'
                    : 'text-[#33466b] hover:bg-muted hover:text-foreground',
            )}
        >
            <Icon
                className="size-[18px] shrink-0"
                strokeWidth={1.8}
                aria-hidden
            />
            <span className="truncate">{item.label}</span>
        </Link>
    );
}

function CollapsibleNav({
    label,
    icon: Icon,
    items,
    path,
    onNavigate,
    defaultOpen = false,
}: {
    label: string;
    icon: LucideIcon;
    items: NavItem[];
    path: string;
    onNavigate?: () => void;
    defaultOpen?: boolean;
}) {
    const visible = items.filter((item) => item.show);
    const isInSection = visible.some((item) => item.match ? item.match(path) : path === item.href || path.startsWith(`${item.href}/`));
    const [open, setOpen] = useState(isInSection || defaultOpen);

    if (visible.length === 0) {
        return null;
    }

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-expanded={open}
                className={cn(
                    'flex h-10 w-full items-center gap-3 rounded-[10px] px-2.5 text-sm font-medium transition-colors',
                    isInSection
                        ? 'bg-secondary font-semibold text-primary'
                        : 'text-[#33466b] hover:bg-muted hover:text-foreground',
                )}
            >
                <Icon
                    className="size-[18px] shrink-0"
                    strokeWidth={1.8}
                    aria-hidden
                />
                <span className="flex-1 truncate text-left">{label}</span>
                <ChevronDown
                    className={cn(
                        'size-4 shrink-0 transition-transform',
                        open && 'rotate-180',
                    )}
                    aria-hidden
                />
            </button>

            {open && (
                <div className="mt-0.5 ml-5 space-y-0.5 border-l border-border pl-2">
                    {visible.map((item) => (
                        <NavLink
                            key={item.href}
                            item={item}
                            path={path}
                            onNavigate={onNavigate}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function NavGroup({
    label,
    items,
    path,
    onNavigate,
}: {
    label?: string;
    items: NavItem[];
    path: string;
    onNavigate?: () => void;
}) {
    const visible = items.filter((item) => item.show);

    if (visible.length === 0) {
        return null;
    }

    return (
        <div>
            {label && (
                <p className="mb-1.5 px-2.5 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                    {label}
                </p>
            )}

            <div className="space-y-0.5">
                {visible.map((item) => (
                    <NavLink
                        key={item.href}
                        item={item}
                        path={path}
                        onNavigate={onNavigate}
                    />
                ))}
            </div>
        </div>
    );
}

/**
 * Documents appears as one sidebar item.
 * Document Library and Document Types & Categories
 * are intentionally removed from the sidebar.
 */
function DocumentsNav({
    path,
    onNavigate,
}: {
    path: string;
    onNavigate?: () => void;
}) {
    return (
        <NavLink
            item={{
                href: '/documents',
                label: 'Documents',
                icon: FileText,
                show: true,
                match: (p) =>
                    p === '/documents' ||
                    p.startsWith('/documents/'),
            }}
            path={path}
            onNavigate={onNavigate}
        />
    );
}

type ReportLink = { slug: string; label: string; show: boolean };

function ReportsNav({
    path,
    links,
    onNavigate,
}: {
    path: string;
    links: ReportLink[];
    onNavigate?: () => void;
}) {
    const inReports = path === '/reports' || path.startsWith('/reports/');
    const [open, setOpen] = useState(inReports);
    const visible = links.filter((l) => l.show);

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-expanded={open}
                className={cn(
                    'flex h-10 w-full items-center gap-3 rounded-[10px] px-2.5 text-sm font-medium transition-colors',
                    inReports
                        ? 'bg-secondary font-semibold text-primary'
                        : 'text-[#33466b] hover:bg-muted hover:text-foreground',
                )}
            >
                <BarChart3
                    className="size-[18px] shrink-0"
                    strokeWidth={1.8}
                    aria-hidden
                />
                <span className="flex-1 truncate text-left">Reports</span>
                <ChevronDown
                    className={cn(
                        'size-4 shrink-0 transition-transform',
                        open && 'rotate-180',
                    )}
                    aria-hidden
                />
            </button>

            {open && (
                <div className="mt-0.5 ml-5 space-y-0.5 border-l border-border pl-2">
                    <Link
                        href="/reports"
                        onClick={onNavigate}
                        className={cn(
                            'flex h-9 items-center rounded-[10px] px-2.5 text-[13px] transition-colors',
                            path === '/reports'
                                ? 'bg-secondary font-semibold text-primary'
                                : 'text-[#33466b] hover:bg-muted hover:text-foreground',
                        )}
                    >
                        All reports
                    </Link>

                    {visible.map((l) => {
                        const href = `/reports/${l.slug}`;
                        const active = path === href || path.startsWith(`${href}/`);

                        return (
                            <Link
                                key={l.slug}
                                href={href}
                                onClick={onNavigate}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex h-9 items-center rounded-[10px] px-2.5 text-[13px] transition-colors',
                                    active
                                        ? 'bg-secondary font-semibold text-primary'
                                        : 'text-[#33466b] hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <span className="truncate">{l.label}</span>
                            </Link>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

function SidebarNav({
    path,
    onNavigate,
}: {
    path: string;
    onNavigate?: () => void;
}) {
    const { auth } = usePage<SharedProps>().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const primary: NavItem[] = [
        {
            href: '/dashboard',
            label: 'Dashboard',
            icon: LayoutDashboard,
            show: true,
            match: (p) => p === '/dashboard',
        },
        {
            href: '/employees',
            label: 'Employees',
            icon: Users,
            show: can('employees.view'),
            match: (p) =>
                p === '/employees' ||
                (p.startsWith('/employees/') &&
                    !p.startsWith('/employees/lifecycle-templates')),
        },
        {
            href: '/me/employee',
            label: 'My profile',
            icon: UserCircle,
            show: auth.employee_id != null,
            match: (p) =>
                p === '/me/employee' ||
                (!can('employees.view') &&
                    p === `/employees/${auth.employee_id}`),
        },
        {
            href: '/organization/units',
            label: 'Organizational Units',
            icon: Building2,
            show: can('organizational_units.view'),
            match: (p) =>
                p.startsWith('/organization/units') ||
                p.startsWith('/organization/types'),
        },
    ];

    const hr: NavItem[] = [
        {
            href: '/leave',
            label: 'Leave',
            icon: CalendarDays,
            show: true,
        },
        {
            href: '/attendance',
            label: 'Attendance',
            icon: Clock,
            show: true,
        },
        {
            href: '/performance',
            label: 'Performance',
            icon: Award,
            show: can('performance.view') || auth.employee_id != null,
        },
        {
            href: '/employees/lifecycle-templates',
            label: 'Lifecycle checklists',
            icon: ClipboardList,
            show: can('employees.manage_lifecycle_templates'),
        },
    ];

    const crm: NavItem[] = [
        {
            href: '/crm/leads',
            label: 'Leads',
            icon: Target,
            show: can('crm_leads.view'),
        },
        {
            href: '/crm/organizations',
            label: 'Organizations',
            icon: Building2,
            show: can('crm_organizations.view'),
        },
        {
            href: '/crm/contacts',
            label: 'Contacts',
            icon: Users,
            show: can('crm_contacts.view'),
        },
        {
            href: '/crm/customers',
            label: 'Customers',
            icon: Briefcase,
            show: can('crm_customers.view'),
        },
        {
            href: '/crm/opportunities',
            label: 'Opportunities',
            icon: FolderKanban,
            show: can('crm_opportunities.view'),
        },
        {
            href: '/crm/activities',
            label: 'Activities',
            icon: CalendarDays,
            show: can('crm_activities.view'),
        },
        {
            href: '/crm/products',
            label: 'Products catalog',
            icon: Package,
            show: can('crm_settings.view') || can('crm_opportunities.view'),
        },
        {
            href: '/crm/settings/follow-ups',
            label: 'Follow-up rules',
            icon: Clock,
            show: can('crm_settings.view') || can('crm_settings.manage'),
        },
        {
            href: '/crm/settings/custom-fields',
            label: 'Custom fields',
            icon: ShieldCheck,
            show: can('crm_settings.view') || can('crm_settings.manage'),
        },
        {
            href: '/crm/settings/pipeline-stages',
            label: 'Pipeline stages',
            icon: ListOrdered,
            show: can('crm_settings.view'),
        },
        {
            href: '/crm/reports',
            label: 'Reports',
            icon: BarChart3,
            show: can('crm_reports.view'),
        },
    ];

    const audit: NavItem[] = [
        {
            href: '/audit-logs',
            label: 'Audit log',
            icon: ShieldCheck,
            show: can('audit_logs.view'),
        },
        {
            href: '/audit-logs/access-review',
            label: 'Access review',
            icon: ShieldCheck,
            show: can('audit_logs.view_sensitive'),
        },
        {
            href: '/my/activity',
            label: 'My activity',
            icon: ShieldCheck,
            show: true,
        },
    ];

    const operations: NavItem[] = [
        {
            href: '/projects',
            label: 'Project Management',
            icon: FolderKanban,
            show: can('projects.view'),
        },
        {
            href: '/tasks',
            label: 'Task & Deadline Management',
            icon: ListChecks,
            show: can('tasks.view'),
        },
        {
            href: '/tickets',
            label: 'Tickets, Issues & Risks',
            icon: Ticket,
            show: can('tickets.view'),
        },
        {
            href: '/weekly-plans',
            label: 'Weekly Planning',
            icon: CalendarRange,
            show: can('weekly_plans.view'),
        },
        {
            href: '/documents',
            label: 'Documents',
            icon: FileText,
            show: can('documents.view'),
            match: (p) =>
                p === '/documents' ||
                p.startsWith('/documents/'),
        },
        {
            href: '/chat',
            label: 'Chat',
            icon: MessageSquare,
            show: can('chat.view'),
        },
        {
            href: '/meetings',
            label: 'Meetings',
            icon: Video,
            show: can('meetings.view'),
        },
    ];

        const reportLinks: ReportLink[] = [
        { slug: 'monthly-management', label: 'Monthly management report', show: true },
        { slug: 'daily-operations', label: 'Daily operations report', show: true },
        { slug: 'weekly-department', label: 'Weekly department report', show: true },
        { slug: 'weekly-project', label: 'Weekly project report', show: can('projects.view') },
        { slug: 'task-completion', label: 'Task completion', show: can('tasks.view') },
        { slug: 'overdue-work', label: 'Overdue work', show: true },
        { slug: 'tickets', label: 'Tickets', show: can('tickets.view') },
        { slug: 'employee-workload', label: 'Employee workload', show: true },
        { slug: 'meeting-actions', label: 'Meeting actions', show: can('meetings.view') },
        { slug: 'planned-vs-actual', label: 'Planned vs actual', show: true },
        { slug: 'project-milestones', label: 'Project milestones', show: can('projects.view') },
        { slug: 'crm-pipeline', label: 'CRM pipeline', show: can('crm_opportunities.view') },
        { slug: 'hr-summary', label: 'HR summary', show: can('reports.view_hr') && can('employees.view') },
        { slug: 'performance-reviews', label: 'Performance reviews', show: can('performance.view') },
    ];

    const access: NavItem[] = [
        {
            href: '/notifications/settings',
            label: 'Notifications',
            icon: Bell,
            show: can('notifications.manage'),
        },
        {
            href: '/settings/system',
            label: 'System settings',
            icon: Settings,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/lookups',
            label: 'Master data & lookups',
            icon: ShieldCheck,
            show: can('system_settings.view') || can('crm_settings.view') || can('workflow.view'),
            match: (p) => p === '/settings/lookups' || p.startsWith('/settings/lookups/'),
        },
        {
            href: '/workflow/task',
            label: 'Workflows',
            icon: Workflow,
            show: can('workflow.view'),
            match: (p) => p === '/workflow' || p.startsWith('/workflow/'),
        },
        {
            href: '/accounts',
            label: 'User Accounts',
            icon: UserCog,
            show: can('accounts.view'),
        },
        {
            href: '/access/users',
            label: 'User access',
            icon: KeyRound,
            show:
                can('roles.assign') ||
                can('access_grants.view') ||
                can('access_grants.manage'),
        },
        {
            href: '/access/roles',
            label: 'Roles & Permissions',
            icon: ShieldCheck,
            show: can('roles.view'),
        },
        {
            href: '/access/cross-unit',
            label: 'Cross-department',
            icon: Share2,
            show: can('access_sharing.manage'),
        },
    ];

    return (
        <nav
            className="no-scrollbar flex flex-1 flex-col gap-5 overflow-y-auto px-3.5 py-2"
            aria-label="Main"
        >
            <NavGroup
                items={primary}
                path={path}
                onNavigate={onNavigate}
            />

            <CollapsibleNav
                label="HR"
                icon={CalendarDays}
                items={hr}
                path={path}
                onNavigate={onNavigate}
            />

            <CollapsibleNav
                label="CRM"
                icon={Target}
                items={crm}
                path={path}
                onNavigate={onNavigate}
            />

            <CollapsibleNav
                label="Audit log"
                icon={ShieldCheck}
                items={audit}
                path={path}
                onNavigate={onNavigate}
            />

            <CollapsibleNav
                label="Operations"
                icon={FolderKanban}
                items={operations}
                path={path}
                onNavigate={onNavigate}
            />

            {can('reports.view') && (
                <ReportsNav
                    path={path}
                    links={reportLinks}
                    onNavigate={onNavigate}
                />
            )}

            <CollapsibleNav
                label="Access"
                icon={KeyRound}
                items={access}
                path={path}
                onNavigate={onNavigate}
            />
        </nav>
    );
}

function UserCard() {
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user;

    if (!user) {
        return null;
    }

    return (
        <div className="border-t border-border p-3.5">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="flex w-full items-center gap-3 rounded-[10px] p-2 text-left transition-colors hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                    >
                        <Avatar>
                            <AvatarFallback>
                                {initials(user.name)}
                            </AvatarFallback>
                        </Avatar>

                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-[13px] font-semibold">
                                {user.name}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">
                                {user.email}
                            </span>
                        </span>

                        <ChevronsUpDown
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden
                        />
                    </button>
                </DropdownMenuTrigger>

                <DropdownMenuContent
                    side="top"
                    align="start"
                    className="w-60"
                >
                    <DropdownMenuLabel>
                        {user.email}
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onSelect={() => router.visit('/profile')}
                    >
                        <UserCircle />
                        Profile
                    </DropdownMenuItem>

                    <DropdownMenuSeparator />

                    <DropdownMenuItem
                        onSelect={() => router.post('/logout')}
                    >
                        <LogOut />
                        Log out
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

export default function AppLayout({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const path = page.url.split('?')[0] ?? '';
    const [mobileOpen, setMobileOpen] = useState(false);

    return (
        <div className="min-h-screen bg-background">
            {mobileOpen && (
                <button
                    type="button"
                    className="fixed inset-0 z-40 bg-brand-navy/40 lg:hidden"
                    aria-label="Close navigation"
                    onClick={() => setMobileOpen(false)}
                />
            )}

            <aside
                className={cn(
                    'fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-border bg-card transition-transform duration-200 lg:translate-x-0',
                    mobileOpen
                        ? 'translate-x-0'
                        : '-translate-x-full',
                )}
            >
                <div className="flex h-16 shrink-0 items-center justify-between px-5">
                    <Link
                        href="/dashboard"
                        onClick={() => setMobileOpen(false)}
                    >
                        <Logo />
                    </Link>

                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 lg:hidden"
                        onClick={() => setMobileOpen(false)}
                        aria-label="Close menu"
                    >
                        <X />
                    </Button>
                </div>

                <SidebarNav
                    path={path}
                    onNavigate={() => setMobileOpen(false)}
                />

                <UserCard />
            </aside>

            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 flex h-16 items-center gap-3 bg-background/90 px-4 backdrop-blur sm:px-8">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="lg:hidden"
                        onClick={() => setMobileOpen(true)}
                        aria-label="Open menu"
                    >
                        <Menu />
                    </Button>

                    <NotificationBell />
                </header>

                <main className="px-4 pt-2 pb-10 sm:px-8">
                    {children}
                </main>

                <footer className="px-4 pb-6 sm:px-8">
                    <p className="text-center text-xs text-muted-foreground">
                        Powered by AIT Technology
                    </p>
                </footer>
            </div>
        </div>
    );
}
