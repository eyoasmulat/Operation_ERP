import { Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    Bell,
    Briefcase,
    Building2,
    CalendarDays,
    CalendarRange,
    ChevronDown,
    ChevronsUpDown,
    ClipboardList,
    Clock,
    FileText,
    FolderKanban,
    KeyRound,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Menu,
    MessageSquare,
    Package,
    Search,
    Settings,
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
import { type ReactNode, useEffect, useState } from 'react';
import Logo from '@/components/brand/logo';
import NotificationBell from '@/components/layout/notification-bell';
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
                'group flex h-9 items-center gap-3 rounded-xl px-3 text-sm transition-all duration-150',
                active
                    ? 'bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] font-bold text-white shadow-glow'
                    : 'font-semibold text-(--ait-sidebar-text) hover:bg-white/10 hover:text-white',
            )}
        >
            <Icon
                className={cn(
                    'size-[17px] shrink-0 transition-colors',
                    active ? 'text-white' : 'text-(--ait-sidebar-muted) group-hover:text-white',
                )}
                strokeWidth={active ? 2.2 : 1.8}
                aria-hidden
            />
            <span className="flex-1 truncate">{item.label}</span>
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
    const isInSection = visible.some((item) =>
        item.match ? item.match(path) : path === item.href || path.startsWith(`${item.href}/`),
    );
    const [open, setOpen] = useState(isInSection || defaultOpen);

    useEffect(() => {
        if (isInSection) {
            setOpen(true);
        }
    }, [isInSection]);

    if (visible.length === 0) {
        return null;
    }

    return (
        <div className="space-y-1">
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-expanded={open}
                className={cn(
                    'group flex h-9 w-full items-center gap-2.5 rounded-xl px-3 text-xs font-bold tracking-[0.08em] uppercase transition-all duration-150',
                    isInSection && !open
                        ? 'border border-white/25 bg-white/12 font-bold text-white'
                        : 'text-(--ait-sidebar-text) hover:bg-white/10 hover:text-white',
                )}
            >
                <Icon
                    className={cn(
                        'size-4 shrink-0 transition-colors',
                        isInSection ? 'text-white' : 'text-(--ait-sidebar-muted) group-hover:text-white',
                    )}
                    strokeWidth={1.9}
                    aria-hidden
                />
                <span className="flex-1 truncate text-left">{label}</span>
                <ChevronDown
                    className={cn(
                        'size-3.5 shrink-0 transition-transform duration-200',
                        open ? 'rotate-180 text-white' : 'text-(--ait-sidebar-muted) group-hover:text-white',
                    )}
                    aria-hidden
                />
            </button>

            {open && (
                <div className="ml-4 space-y-1 border-l-2 border-white/15 pl-2.5">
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
                <p className="mb-1.5 px-2.5 text-[11px] font-semibold tracking-[0.1em] text-(--ait-sidebar-muted) uppercase">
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
            label: 'CRM settings',
            icon: Settings,
            show: can('crm_settings.view') || can('crm_settings.manage'),
            match: (p) => p.startsWith('/crm/settings/'),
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

    const reportLinks = [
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

    const reports: NavItem[] = [
        {
            href: '/reports',
            label: 'All reports',
            icon: BarChart3,
            show: true,
            match: (p) => p === '/reports',
        },
        ...reportLinks.map((l) => ({
            href: `/reports/${l.slug}`,
            label: l.label,
            icon: BarChart3,
            show: l.show,
        })),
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
            className="no-scrollbar flex flex-1 flex-col gap-3 overflow-y-auto px-3.5 py-4"
            aria-label="Main"
        >
            <NavGroup
                items={primary}
                path={path}
                onNavigate={onNavigate}
            />

            <div className="border-t border-(--ait-sidebar-divider)" />

            <CollapsibleNav
                label="HR"
                icon={CalendarDays}
                items={hr}
                path={path}
                onNavigate={onNavigate}
            />

            <div className="border-t border-(--ait-sidebar-divider)" />

            <CollapsibleNav
                label="CRM"
                icon={Target}
                items={crm}
                path={path}
                onNavigate={onNavigate}
            />

            <div className="border-t border-(--ait-sidebar-divider)" />

            <CollapsibleNav
                label="Audit log"
                icon={ShieldCheck}
                items={audit}
                path={path}
                onNavigate={onNavigate}
            />

            <div className="border-t border-(--ait-sidebar-divider)" />

            <CollapsibleNav
                label="Operations"
                icon={FolderKanban}
                items={operations}
                path={path}
                onNavigate={onNavigate}
            />

            {can('reports.view') && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="Reports"
                        icon={BarChart3}
                        items={reports}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            <div className="border-t border-(--ait-sidebar-divider)" />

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
        <div className="border-t border-(--ait-sidebar-divider) bg-white/[0.04] p-3.5">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="flex w-full items-center gap-3 rounded-xl p-2 text-left transition-colors hover:bg-white/10 focus-visible:ring-3 focus-visible:ring-white/30 focus-visible:outline-none"
                    >
                        <Avatar className="ring-2 ring-white/25">
                            <AvatarFallback className="bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-xs font-bold text-white">
                                {initials(user.name)}
                            </AvatarFallback>
                        </Avatar>

                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-[13px] font-bold text-white">
                                {user.name}
                            </span>
                            <span className="block truncate text-xs text-(--ait-sidebar-muted)">
                                {user.email}
                            </span>
                        </span>

                        <ChevronsUpDown
                            className="size-4 shrink-0 text-(--ait-sidebar-muted)"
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
                    className="fixed inset-0 z-40 bg-[#0A1F44]/40 backdrop-blur-xs lg:hidden"
                    aria-label="Close navigation"
                    onClick={() => setMobileOpen(false)}
                />
            )}

            <aside
                className={cn(
                    'bg-sapphire fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-[#0a1f44] transition-transform duration-200 lg:translate-x-0',
                    mobileOpen ? 'translate-x-0' : '-translate-x-full',
                )}
            >
                <div className="relative flex h-20 shrink-0 items-center justify-between border-b border-white/10 px-5">
                    <Link
                        href="/dashboard"
                        onClick={() => setMobileOpen(false)}
                        className="flex items-center gap-3 transition-opacity hover:opacity-90"
                    >
                        <div className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-xl bg-white shadow-[0_2px_10px_rgba(0,0,0,0.28)]">
                            <Logo markClassName="h-7" showWordmark={false} />
                        </div>
                        <div className="flex flex-col">
                            <span className="text-[15px] font-black tracking-tight text-white leading-tight">
                                AIT Technology
                            </span>
                            <span className="text-[10px] font-bold tracking-[0.08em] text-(--ait-sidebar-muted) uppercase">
                                Operation ERP
                            </span>
                        </div>
                    </Link>

                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 text-(--ait-sidebar-muted) hover:bg-white/10 hover:text-white lg:hidden"
                        onClick={() => setMobileOpen(false)}
                        aria-label="Close menu"
                    >
                        <X className="size-5" />
                    </Button>
                </div>

                <SidebarNav
                    path={path}
                    onNavigate={() => setMobileOpen(false)}
                />

                <UserCard />
            </aside>

            <div className="flex min-h-screen flex-col lg:pl-64">
                <header className="sticky top-0 z-30 flex h-20 shrink-0 items-center justify-between gap-4 border-b border-border bg-card/95 px-4 backdrop-blur-md shadow-xs sm:px-8">
                    <div className="flex min-w-0 items-center gap-3">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="text-foreground hover:bg-muted lg:hidden"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Open menu"
                        >
                            <Menu />
                        </Button>

                        {/* Mobile page-context title when sidebar is hidden */}
                        <span className="truncate text-sm font-bold text-foreground sm:hidden">
                            {path === '/dashboard' || path === ''
                                ? 'Dashboard'
                                : path.split('/')[1]?.replace('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase())}
                        </span>

                        {/* Search affordance: white pill with border, ⌘K, and 1-line focus ring */}
                        <div className="hidden w-72 items-center gap-2.5 rounded-xl border border-input bg-card px-3.5 py-2 text-sm text-muted-foreground shadow-xs transition-all hover:border-primary/40 focus-within:border-primary focus-within:ring-3 focus-within:ring-ring/20 sm:flex md:w-80">
                            <Search className="size-4 shrink-0 text-primary" aria-hidden />
                            <span className="flex-1 truncate text-xs font-medium text-muted-foreground">
                                Quick search...
                            </span>
                            <kbd className="inline-flex items-center rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground shadow-2xs">
                                ⌘K
                            </kbd>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <NotificationBell />
                    </div>
                </header>

                <main className="canvas-ground flex-1 px-4 pt-6 pb-10 sm:px-8">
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
