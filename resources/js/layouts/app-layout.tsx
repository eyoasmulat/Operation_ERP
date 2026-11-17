import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    Award,
    BarChart3,
    Bell,
    Briefcase,
    Building2,
    CalendarDays,
    CalendarRange,
    ChevronDown,
    ChevronRight,
    ChevronsUpDown,
    ClipboardList,
    Clock,
    FileText,
    FileUp,
    FolderKanban,
    Hash,
    KeyRound,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Megaphone,
    Menu,
    MessageSquare,
    Package,
    Plus,
    Search,
    Settings,
    Share2,
    ShieldCheck,
    Sliders,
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
import CommandPalette from '@/components/common/command-palette';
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
    icon?: LucideIcon;
    show: boolean;
    exact?: boolean;
    match?: (path: string) => boolean;
    children?: NavItem[];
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
    const visibleChildren = item.children?.filter((c) => c.show) ?? [];
    const hasChildren = visibleChildren.length > 0;

    const isChildActive = (child: NavItem) => {
        if (child.match) {
            return child.match(path);
        }
        if (child.exact) {
            return path === child.href;
        }
        return path === child.href || path.startsWith(`${child.href}/`);
    };

    const hasActiveChild = hasChildren && visibleChildren.some(isChildActive);
    const [open, setOpen] = useState(hasActiveChild);

    useEffect(() => {
        if (hasActiveChild) {
            setOpen(true);
        }
    }, [hasActiveChild]);

    const isParentCurrent = item.match
        ? item.match(path)
        : !hasChildren
            ? item.exact
                ? path === item.href
                : path === item.href || path.startsWith(`${item.href}/`)
            : !hasActiveChild && (path === item.href || path.startsWith(`${item.href}/`));

    const Icon = item.icon;

    if (!hasChildren) {
        return (
            <Link
                href={item.href}
                onClick={onNavigate}
                aria-current={isParentCurrent ? 'page' : undefined}
                className={cn(
                    'group flex h-9 items-center gap-3 rounded-xl px-3 text-sm transition-all duration-150',
                    isParentCurrent
                        ? 'bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] font-bold text-white shadow-glow'
                        : 'font-semibold text-(--ait-sidebar-text) hover:bg-white/10 hover:text-white',
                )}
            >
                {Icon && (
                    <Icon
                        className={cn(
                            'size-[17px] shrink-0 transition-colors',
                            isParentCurrent ? 'text-white' : 'text-(--ait-sidebar-muted) group-hover:text-white',
                        )}
                        strokeWidth={isParentCurrent ? 2.2 : 1.8}
                        aria-hidden
                    />
                )}
                <span className="flex-1 truncate">{item.label}</span>
            </Link>
        );
    }

    return (
        <div className="space-y-1">
            <div className="flex items-center">
                <Link
                    href={item.href}
                    onClick={onNavigate}
                    aria-current={isParentCurrent ? 'page' : undefined}
                    className={cn(
                        'group flex h-9 flex-1 items-center gap-3 rounded-xl px-3 text-sm transition-all duration-150',
                        isParentCurrent
                            ? 'bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] font-bold text-white shadow-glow'
                            : hasActiveChild && !open
                                ? 'border border-white/25 bg-white/12 font-bold text-white'
                                : hasActiveChild && open
                                    ? 'font-bold text-white'
                                    : 'font-semibold text-(--ait-sidebar-text) hover:bg-white/10 hover:text-white',
                    )}
                >
                    {Icon && (
                        <Icon
                            className={cn(
                                'size-[17px] shrink-0 transition-colors',
                                isParentCurrent || hasActiveChild ? 'text-white' : 'text-(--ait-sidebar-muted) group-hover:text-white',
                            )}
                            strokeWidth={isParentCurrent ? 2.2 : 1.8}
                            aria-hidden
                        />
                    )}
                    <span className="flex-1 truncate">{item.label}</span>
                </Link>
                <button
                    type="button"
                    onClick={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        setOpen(!open);
                    }}
                    aria-expanded={open}
                    aria-label={`Toggle ${item.label} sub-items`}
                    className="flex size-9 items-center justify-center rounded-xl text-(--ait-sidebar-muted) transition-colors hover:bg-white/10 hover:text-white"
                >
                    <ChevronDown
                        className={cn(
                            'size-3.5 shrink-0 transition-transform duration-200',
                            open && 'rotate-180 text-white',
                        )}
                        aria-hidden
                    />
                </button>
            </div>

            {open && (
                <div className="mt-1 ml-5 space-y-1 border-l-2 border-white/15 pl-2.5">
                    {visibleChildren.map((child) => {
                        const childActive = isChildActive(child);

                        return (
                            <Link
                                key={child.href}
                                href={child.href}
                                onClick={onNavigate}
                                aria-current={childActive ? 'page' : undefined}
                                className={cn(
                                    'group flex h-9 items-center gap-2 rounded-xl px-3 text-[13px] transition-all duration-150',
                                    childActive
                                        ? 'bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] font-bold text-white shadow-glow'
                                        : 'font-medium text-(--ait-sidebar-text) hover:bg-white/10 hover:text-white',
                                )}
                            >
                                {childActive && (
                                    <span className="size-1.5 rounded-full bg-[#38BDF8] shadow-[0_0_6px_#38BDF8]" aria-hidden />
                                )}
                                <span className="flex-1 truncate">{child.label}</span>
                            </Link>
                        );
                    })}
                </div>
            )}
        </div>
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
    const isItemInPath = (item: NavItem) => {
        if (item.match && item.match(path)) {
            return true;
        }
        if (item.exact ? path === item.href : path === item.href || path.startsWith(`${item.href}/`)) {
            return true;
        }
        if (
            item.children?.some(
                (c) =>
                    c.show &&
                    (c.match
                        ? c.match(path)
                        : c.exact
                            ? path === c.href
                            : path === c.href || path.startsWith(`${c.href}/`)),
            )
        ) {
            return true;
        }
        return false;
    };
    const isInSection = visible.some(isItemInPath);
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
            href: '/calendar',
            label: 'Calendar',
            icon: CalendarDays,
            show: true,
            match: (p) => p.startsWith('/calendar'),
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
            href: "/leave",
            label: "Leave",
            icon: CalendarDays,
            show: can("leave.view"),
            match: (p) => p.startsWith("/leave"),
            children: [
                { href: "/leave", label: "Leave", show: true, exact: true },
                {
                    href: "/leave/types",
                    label: "Leave types",
                    show:
                        can("leave.manage_types") ||
                        can("leave.manage_settings"),
                },
                {
                    href: "/leave/holidays",
                    label: "Company holidays",
                    show:
                        can("leave.manage_types") ||
                        can("leave.manage_settings"),
                },
            ],
        },
        {
            href: "/attendance",
            label: "Attendance",
            icon: Clock,
            show: can("attendance.view"),
            match: (p) => p.startsWith("/attendance"),
            children: [
                {
                    href: "/attendance",
                    label: "Records",
                    show: true,
                    exact: true,
                },
                {
                    href: "/attendance/schedules",
                    label: "Work schedules",
                    show:
                        can("attendance.manage_schedules") ||
                        can("attendance.manage_settings"),
                },
                {
                    href: "/attendance/corrections",
                    label: "Correction requests",
                    show:
                        can("attendance.manage") ||
                        can("attendance.manage_settings"),
                },
                {
                    href: "/attendance/statuses",
                    label: "Attendance statuses",
                    show:
                        can("attendance.manage_settings") ||
                        can("attendance.manage"),
                },
            ],
        },
        {
            href: "/performance",
            label: "Performance",
            icon: Award,
            show: can("performance.view"),
            match: (p) => p.startsWith("/performance"),
            children: [
                {
                    href: "/performance",
                    label: "Reviews",
                    show: can("performance.view"),
                    exact: true,
                },
                {
                    href: "/performance/me",
                    label: "My performance",
                    show: can("performance.view"),
                },
                {
                    href: "/performance/team",
                    label: "My team",
                    show: can("performance.view"),
                },
                { href: "/performance/goals", label: "Goals", show: can("performance.view") },
                {
                    href: "/performance/feedback",
                    label: "Feedback",
                    show: can("performance.view"),
                },
                {
                    href: "/performance/development",
                    label: "Development",
                    show: can("performance.view"),
                },
                {
                    href: "/performance/reports",
                    label: "Reports",
                    show: can("performance.view"),
                },
                {
                    href: "/performance/cycles",
                    label: "Cycles",
                    show:
                        can("performance.manage_settings") ||
                        can("performance.configure"),
                },
                {
                    href: "/performance/criteria",
                    label: "Criteria",
                    show:
                        can("performance.manage_settings") ||
                        can("performance.configure"),
                },
            ],
        },
        {
            href: "/employees/lifecycle-templates",
            label: "Lifecycle checklists",
            icon: ClipboardList,
            show: can("employees.manage_lifecycle_templates"),
        },
    ];

    const crm: NavItem[] = [
        {
            href: '/crm/leads',
            label: 'Leads',
            icon: Target,
            show: can('crm_leads.view'),
            match: (p) => p.startsWith('/crm/leads'),
            children: [
                { href: '/crm/leads', label: 'All Leads', show: true, exact: true },
                { href: '/crm/leads/nurture', label: 'Nurture Queue', show: true },
                { href: '/crm/leads/assignment', label: 'Assignment & Capacity', show: can('crm_leads.manage') || can('crm_settings.manage') || can('crm_leads.edit') },
                { href: '/crm/leads/sources', label: 'Lead Sources', show: can('crm_leads.manage_settings') },
                { href: '/workflow/lead', label: 'Workflow Rules', show: can('workflow.view') || can('crm_leads.manage_settings') },
            ],
        },
        {
            href: '/crm/organizations',
            label: 'Organizations',
            icon: Building2,
            show: can('crm_organizations.view'),
            match: (p) => p.startsWith('/crm/organizations'),
            children: [
                { href: '/crm/organizations', label: 'All Organizations', show: true, exact: true },
                { href: '/crm/organizations/types', label: 'Organization Types', show: can('crm_organizations.manage_settings') },
                { href: '/crm/organizations/industries', label: 'Industries', show: can('crm_organizations.manage_settings') },
            ],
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
            match: (p) => p.startsWith('/crm/customers'),
            children: [
                { href: '/crm/customers', label: 'All Customers', show: true, exact: true },
                // { href: '/crm/customers/statuses', label: 'Account Statuses', show: can('crm_customers.manage_settings') },
                // { href: '/crm/customers/document-categories', label: 'Document Categories', show: can('crm_customers.manage_settings') },
            ],
        },
        {
            href: '/crm/schools',
            label: 'Schools',
            icon: Building2,
            show: can('crm_customers.view'),
            match: (p) => p.startsWith('/crm/schools'),
            children: [
                { href: '/crm/schools', label: 'All Schools', show: true, exact: true },
                { href: '/crm/schools/dashboard', label: 'Executive Dashboard', show: true },
                { href: '/crm/schools/kyc', label: 'KYC Queue', show: true },
                { href: '/crm/schools/stage-categories', label: 'Stage Categories', show: true },
                { href: '/crm/schools/stage-tasks', label: 'Stage Tasks', show: true },
                { href: '/crm/schools/checklist-templates', label: 'Checklist Templates', show: true },
                { href: '/crm/schools/document-types', label: 'Required Documents', show: can('crm_customers.manage_settings') || can('crm_customers.update') },
                { href: '/crm/schools/types', label: 'School Types', show: can('crm_customers.manage_settings') || can('crm_customers.update') },
            ],
        },
        {
            href: '/crm/opportunities',
            label: 'Opportunities',
            icon: FolderKanban,
            show: can('crm_opportunities.view'),
            match: (p) => p.startsWith('/crm/opportunities'),
            children: [
                { href: '/crm/opportunities', label: 'All Opportunities', show: true, exact: true },
                { href: '/crm/opportunities/board', label: 'Kanban Board', show: true },
                { href: '/crm/opportunities/stages', label: 'Pipeline Stages', show: can('crm_opportunities.manage_settings') },
                { href: '/crm/opportunities/lost-reasons', label: 'Closed Lost Reasons', show: can('crm_opportunities.manage_settings') },
            ],
        },
        {
            href: '/crm/products',
            label: 'Products Catalog',
            icon: Package,
            show: can('crm_settings.view') || can('crm_opportunities.view'),
            match: (p) => p.startsWith('/crm/products'),
            children: [
                { href: '/crm/products', label: 'All Products', show: true, exact: true },
                { href: '/crm/products/types', label: 'Product Types', show: true, }
            ]
        },
        {
            href: '/crm/activities',
            label: 'Activities',
            icon: CalendarDays,
            show: can('crm_activities.view'),
            match: (p) => p.startsWith('/crm/activities'),
            children: [
                { href: '/crm/activities', label: 'All Activities', show: true, exact: true },
                { href: '/crm/activities/types', label: 'Activity Types', show: can('crm_activities.manage_settings') },
                // { href: '/crm/activities/statuses', label: 'Activity Statuses', show: can('crm_activities.manage_settings') },
            ],
        },
        {
            href: '/crm/settings/follow-ups',
            label: 'CRM settings',
            icon: Settings,
            show: can('crm_settings.view') || can('crm_settings.manage'),
            match: (p) => p.startsWith('/crm/settings/'),
            children: [
                { href: '/crm/settings/follow-ups', label: 'Follow-Up Rules', show: true },
                { href: '/crm/settings/custom-fields', label: 'Custom Fields', show: true },
                { href: '/crm/settings/pipeline-stages', label: 'Pipeline Stages', show: true },
            ],
        },
        {
            href: '/crm/campaigns',
            label: 'Campaigns',
            icon: Megaphone,
            show: can('crm_campaigns.view'),
            match: (p) => p.startsWith('/crm/campaigns') || p.startsWith('/crm/segments'),
            children: [
                { href: '/crm/campaigns', label: 'All Campaigns', show: true, exact: true },
                { href: '/crm/segments', label: 'Audience Segments', show: can('crm_segments.view') },
                { href: '/crm/campaigns/types', label: 'Campaign Types', show: can('crm_campaigns.manage_settings') },
                { href: '/crm/campaigns/statuses', label: 'Campaign Statuses', show: can('crm_campaigns.manage_settings') },
            ],
        },
        {
            href: '/crm/reports',
            label: 'Reports',
            icon: BarChart3,
            show: can('crm_reports.view'),
        },
        {
            href: '/crm/tickets',
            label: 'Support Tickets',
            icon: Ticket,
            show: can('crm_customers.view'),
            match: (p) => p.startsWith('/crm/tickets'),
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
            show: can('audit_logs.view'),
        },
    ];

    const operations: NavItem[] = [
        {
            href: '/projects',
            label: 'Project',
            icon: FolderKanban,
            show: can('projects.view'),
            match: (p) => p.startsWith('/projects') || p.startsWith('/workflow/project'),
            children: [
                { href: '/projects', label: 'All Projects', show: true, exact: true },
                { href: '/projects/risk-categories', label: 'Risk Categories', show: can('projects.manage_settings') || can('projects.manage_risks') },
                { href: '/workflow/project', label: 'Workflow Rules', show: can('workflow.view') },
            ],
        },
        {
            href: '/tasks',
            label: 'Task & Deadline',
            icon: ListChecks,
            show: can('tasks.view'),
            match: (p) => p.startsWith('/tasks') || p.startsWith('/workflow/task'),
            children: [
                { href: '/tasks', label: 'All Tasks', show: true, exact: true },
                { href: '/timesheets', label: 'Timesheets', show: true },
                { href: '/tasks/priorities', label: 'Priorities', show: can('tasks.manage_settings') },
                { href: '/workflow/task', label: 'Workflow Rules', show: can('workflow.view') },
            ],
        },
        {
            href: '/tickets',
            label: 'Tickets',
            icon: Ticket,
            show: can('tickets.view'),
            match: (p) => p.startsWith('/tickets'),
            children: [
                { href: '/tickets', label: 'All Tickets', show: true, exact: true },
                { href: '/tickets/analytics', label: 'Analytics', show: can('tickets.view') },
                { href: '/tickets/types', label: 'Ticket Types', show: can('tickets.manage_types') },
                { href: '/tickets/categories', label: 'Categories', show: can('tickets.manage_types') },
                { href: '/tickets/priorities', label: 'Priorities', show: can('tickets.manage_types') },
                { href: '/tickets/severities', label: 'Severities', show: can('tickets.manage_types') },
                { href: '/tickets/statuses', label: 'Statuses', show: can('workflow.view') || can('tickets.manage_types') },
                { href: '/tickets/settings', label: 'Settings', show: can('tickets.manage_types') },
            ],
        },
        {
            href: '/weekly-plans',
            label: 'Weekly Planning',
            icon: CalendarRange,
            show: can('weekly_plans.view'),
            match: (p) => p.startsWith('/weekly-plans'),
            children: [
                { href: '/weekly-plans', label: 'All plans', show: true, exact: true },
                { href: '/weekly-plans/my-week', label: 'My week', show: true },
                { href: '/weekly-plans/review', label: 'Awaiting review', show: true },
                { href: '/weekly-plans/rollup', label: 'Week rollup', show: true },
                { href: '/weekly-plans/commitment-statuses', label: 'Commitment statuses', show: can('weekly_plans.manage_settings') },
            ],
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
            href: '/accounts',
            label: 'User Accounts',
            icon: UserCog,
            show: can('accounts.view'),
        },
        {
            href: '/access/cross-unit',
            label: 'Cross-department',
            icon: Share2,
            show: can('access_sharing.manage'),
        },
        {
            href: '/workflow/task',
            label: 'Workflows',
            icon: Workflow,
            show: can('workflow.view'),
            match: (p) => p === '/workflow' || p.startsWith('/workflow/'),
        },
    ];

    const systemSettings: NavItem[] = [
        {
            href: '/settings/system/general',
            label: 'General',
            icon: Sliders,
            show: can('system_settings.view'),
            match: (p) => p === '/settings/system' || p === '/settings/system/general',
        },
        {
            href: '/settings/system/security',
            label: 'Sign-in & sessions',
            icon: ShieldCheck,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/numbering',
            label: 'Reference numbers',
            icon: Hash,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/uploads',
            label: 'File uploads',
            icon: FileUp,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/documents',
            label: 'Business documents',
            icon: FileText,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/tasks',
            label: 'Tasks & deadlines',
            icon: ListChecks,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/projects',
            label: 'Projects',
            icon: FolderKanban,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/tickets',
            label: 'Tickets',
            icon: Ticket,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/weekly_plans',
            label: 'Weekly planning',
            icon: CalendarRange,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/leave',
            label: 'Leave',
            icon: CalendarDays,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/performance',
            label: 'Performance reviews',
            icon: Award,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/crm',
            label: 'CRM',
            icon: Target,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/reminders',
            label: 'Reminder timing',
            icon: Clock,
            show: can('system_settings.view'),
        },
        {
            href: '/settings/system/status',
            label: 'System status',
            icon: Activity,
            show: can('system_settings.view'),
        },
        {
            href: '/notifications/settings',
            label: 'Notification rules',
            icon: Bell,
            show: can('notifications.manage'),
            match: (p) => p.startsWith('/notifications/settings'),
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

            {hr.some((i) => i.show) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="HR"
                        icon={CalendarDays}
                        items={hr}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            {crm.some((i) => i.show) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="CRM"
                        icon={Target}
                        items={crm}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            {audit.some((i) => i.show) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="Audit log"
                        icon={ShieldCheck}
                        items={audit}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            {operations.some((i) => i.show) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="Operations"
                        icon={FolderKanban}
                        items={operations}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            {can('reports.view') && reports.some((i) => i.show) && (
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

            {access.some((i) => i.show) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="Access"
                        icon={KeyRound}
                        items={access}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}

            {(can('system_settings.view') || can('notifications.manage')) && (
                <>
                    <div className="border-t border-(--ait-sidebar-divider)" />
                    <CollapsibleNav
                        label="System"
                        icon={Settings}
                        items={systemSettings}
                        path={path}
                        onNavigate={onNavigate}
                    />
                </>
            )}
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

function getBreadcrumbs(path: string): { label: string; href?: string }[] {
    const clean = path.replace(/^\/|\/$/g, '');
    if (!clean || clean === 'dashboard') {
        return [{ label: 'Dashboard' }];
    }

    const segments = clean.split('/');
    const moduleLabels: Record<string, string> = {
        crm: 'CRM',
        hr: 'HR',
        attendance: 'Attendance',
        leave: 'Leave',
        payroll: 'Payroll',
        performance: 'Performance',
        recruitment: 'Recruitment',
        assets: 'Assets',
        documents: 'Documents',
        procurement: 'Procurement',
        inventory: 'Inventory',
        projects: 'Projects',
        finance: 'Finance',
        accounting: 'Accounting',
        tickets: 'Tickets',
        reports: 'Reports',
        settings: 'Settings',
        users: 'Users',
        roles: 'Roles & Permissions',
        audit: 'Audit Logs',
        profile: 'Profile',
        notifications: 'Notifications',
    };

    const crumbs: { label: string; href?: string }[] = [];
    let currentPath = '';

    segments.forEach((seg, index) => {
        currentPath += `/${seg}`;
        const isLast = index === segments.length - 1;
        let formatted = /^\d+$/.test(seg)
            ? `#${seg}`
            : (moduleLabels[seg.toLowerCase()] ??
                seg.replace(/[-_]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()));
        if (formatted.toLowerCase() === 'show') {
            formatted = 'Details';
        }

        crumbs.push({
            label: formatted,
            href: isLast ? undefined : currentPath,
        });
    });

    return crumbs;
}

export default function AppLayout({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const path = page.url.split('?')[0] ?? '';
    const { auth } = page.props;
    const user = auth?.user;
    const permissions = auth?.permissions ?? [];
    const can = (permission: string) =>
        permissions.includes(permission) ||
        permissions.includes(permission.replace('.create', '.manage'));

    const quickCreateItems = [
        {
            label: 'New Lead',
            href: '/crm/leads/create',
            icon: Target,
            iconClass: 'text-primary',
            permission: 'crm_leads.create',
        },
        {
            label: 'New Opportunity',
            href: '/crm/opportunities/create',
            icon: FolderKanban,
            iconClass: 'text-indigo-600',
            permission: 'crm_opportunities.create',
        },
        {
            label: 'New Customer',
            href: '/crm/customers/create',
            icon: Building2,
            iconClass: 'text-emerald-600',
            permission: 'crm_customers.create',
        },
        {
            label: 'New Activity',
            href: '/crm/activities/create',
            icon: Activity,
            iconClass: 'text-amber-600',
            permission: 'crm_activities.create',
        },
        {
            label: 'New Task',
            href: '/tasks/create',
            icon: ListChecks,
            iconClass: 'text-blue-600',
            permission: 'tasks.create',
        },
        {
            label: 'New Meeting',
            href: '/meetings/create',
            icon: CalendarDays,
            iconClass: 'text-purple-600',
            permission: 'meetings.create',
        },
        {
            label: 'New Project',
            href: '/projects/create',
            icon: Briefcase,
            iconClass: 'text-teal-600',
            permission: 'projects.create',
        },
        {
            label: 'New Ticket',
            href: '/tickets/create',
            icon: Ticket,
            iconClass: 'text-rose-600',
            permission: 'tickets.create',
        },
    ].filter((item) => can(item.permission));

    const isDashboard = path === '/dashboard' || path === '';
    const breadcrumbs = getBreadcrumbs(path);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);

    const handleBack = () => {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            router.visit('/dashboard');
        }
    };

    // ⌘K / Ctrl+K opens the global quick-search palette from anywhere in the app.
    useEffect(() => {
        const togglePalette = (event: globalThis.KeyboardEvent) => {
            if (!event.metaKey && !event.ctrlKey) {
                return;
            }
            if (event.altKey || event.shiftKey || event.key.toLowerCase() !== 'k') {
                return;
            }

            event.preventDefault();
            setPaletteOpen((open) => !open);
        };

        window.addEventListener('keydown', togglePalette);

        return () => window.removeEventListener('keydown', togglePalette);
    }, []);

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
                        <Logo markClassName="h-9" showWordmark={false} />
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
                <header className="sticky top-0 z-30 flex h-20 shrink-0 items-center justify-between gap-3 border-b border-border bg-card/95 px-4 backdrop-blur-md shadow-xs sm:px-8">
                    {/* Left: Mobile toggle, Back button, and Breadcrumb navigation */}
                    <div className="flex min-w-0 items-center gap-2 sm:gap-3">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-9 rounded-xl text-foreground hover:bg-muted lg:hidden"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Open menu"
                        >
                            <Menu className="size-5" />
                        </Button>

                        {/* Back navigation button */}
                        <Button
                            variant="ghost"
                            size="icon"
                            onClick={handleBack}
                            disabled={isDashboard}
                            title={isDashboard ? 'Already on Dashboard' : 'Back to previous page'}
                            aria-label="Back to previous page"
                            className={cn(
                                'size-9 rounded-xl border border-border/70 bg-card text-foreground shadow-2xs transition-all hover:bg-muted hover:border-border active:scale-95',
                                isDashboard && 'opacity-40 cursor-not-allowed hover:bg-card hover:border-border/70',
                            )}
                        >
                            <ArrowLeft className="size-4" />
                        </Button>

                        <div className="hidden h-5 w-px bg-border/70 sm:block" />

                        {/* Breadcrumbs for desktop */}
                        <nav aria-label="Breadcrumb" className="hidden items-center gap-1.5 text-xs font-medium sm:flex">
                            {breadcrumbs.map((crumb, idx) => {
                                const isLast = idx === breadcrumbs.length - 1;
                                return (
                                    <div key={idx} className="flex items-center gap-1.5">
                                        {idx > 0 && (
                                            <ChevronRight className="size-3.5 text-muted-foreground/60" />
                                        )}
                                        {crumb.href && !isLast ? (
                                            <Link
                                                href={crumb.href}
                                                className="rounded-md px-1.5 py-0.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                            >
                                                {crumb.label}
                                            </Link>
                                        ) : (
                                            <span
                                                className={cn(
                                                    'px-1.5 py-0.5 truncate max-w-[200px]',
                                                    isLast
                                                        ? 'font-bold text-foreground'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {crumb.label}
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                        </nav>

                        {/* Mobile current section title */}
                        <span className="truncate text-sm font-bold text-foreground sm:hidden">
                            {breadcrumbs[breadcrumbs.length - 1]?.label ?? 'Dashboard'}
                        </span>
                    </div>

                    {/* Center: Quick Search palette */}
                    <div className="flex flex-1 justify-center max-w-md px-2">
                        <button
                            type="button"
                            onClick={() => setPaletteOpen(true)}
                            aria-label="Open quick search"
                            aria-keyshortcuts="Meta+K Control+K"
                            className="hidden w-full items-center gap-2.5 rounded-xl border border-input bg-background/60 px-3.5 py-2 text-sm text-muted-foreground shadow-2xs transition-all hover:border-primary/40 hover:bg-background focus-visible:border-primary focus-visible:ring-3 focus-visible:ring-ring/20 md:flex"
                        >
                            <Search className="size-4 shrink-0 text-primary" aria-hidden />
                            <span className="flex-1 truncate text-left text-xs font-medium text-muted-foreground">
                                Quick search...
                            </span>
                            <kbd className="inline-flex items-center rounded border border-border bg-muted/70 px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground shadow-2xs">
                                ⌘K
                            </kbd>
                        </button>
                    </div>

                    {/* Right: + New button, Notification bell, User profile */}
                    <div className="flex items-center gap-2 sm:gap-3">
                        {/* Quick create button (permission-checked: only visible if user has create access) */}
                        {quickCreateItems.length > 0 && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        size="sm"
                                        className="hidden h-9 items-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-semibold text-primary-foreground shadow-xs hover:bg-primary/90 sm:inline-flex"
                                    >
                                        <Plus className="size-3.5" />
                                        <span>New</span>
                                        <ChevronDown className="size-3 opacity-70" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-52">
                                    <DropdownMenuLabel className="text-xs text-muted-foreground font-semibold">
                                        Quick Create
                                    </DropdownMenuLabel>
                                    {quickCreateItems.map((item) => {
                                        const ItemIcon = item.icon;
                                        return (
                                            <DropdownMenuItem
                                                key={item.href}
                                                onSelect={() => router.visit(item.href)}
                                            >
                                                <ItemIcon className={cn('mr-2 size-4', item.iconClass)} />
                                                <span>{item.label}</span>
                                            </DropdownMenuItem>
                                        );
                                    })}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}

                        <div className="hidden h-5 w-px bg-border/70 sm:block" />

                        {/* Notification Bell */}
                        <NotificationBell />

                        {/* User menu in header */}
                        {user && (
                            <>
                                <div className="hidden h-5 w-px bg-border/70 sm:block" />
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            className="flex items-center gap-2 rounded-xl p-1 transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            aria-label="User account menu"
                                        >
                                            <Avatar className="size-8 ring-1 ring-border shadow-2xs">
                                                <AvatarFallback className="bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-xs font-bold text-white">
                                                    {initials(user.name)}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span className="hidden text-left md:block">
                                                <span className="block truncate text-xs font-bold text-foreground max-w-[110px]">
                                                    {user.name}
                                                </span>
                                            </span>
                                            <ChevronDown className="hidden size-3.5 text-muted-foreground md:block" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-56">
                                        <DropdownMenuLabel className="font-normal">
                                            <div className="flex flex-col space-y-1">
                                                <p className="text-sm font-semibold leading-none text-foreground">{user.name}</p>
                                                <p className="text-xs leading-none text-muted-foreground">{user.email}</p>
                                            </div>
                                        </DropdownMenuLabel>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem onSelect={() => router.visit('/profile')}>
                                            <UserCircle className="mr-2 size-4" />
                                            <span>Profile</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem onSelect={() => router.visit('/dashboard')}>
                                            <LayoutDashboard className="mr-2 size-4" />
                                            <span>Dashboard</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem onSelect={() => router.post('/logout')}>
                                            <LogOut className="mr-2 size-4" />
                                            <span>Log out</span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </>
                        )}
                    </div>

                    <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
                </header>

                <main className="flex-1 px-4 pt-6 pb-10 sm:px-8">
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
