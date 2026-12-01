import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    Award,
    BarChart3,
    Bell,
    BookOpen,
    Briefcase,
    Building2,
    CalendarDays,
    CalendarRange,
    ChevronDown,
    ChevronsUpDown,
    ClipboardList,
    Clock,
    Repeat,
    FileText,
    FileUp,
    FolderKanban,
    Hash,
    Key,
    KeyRound,
    Landmark,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Megaphone,
    MessageSquare,
    Package,
    PanelLeftClose,
    PanelLeftOpen,
    Percent,
    Receipt,
    Search,
    Server,
    Settings,
    Share2,
    ShieldCheck,
    ShoppingCart,
    Sliders,
    Tags,
    Target,
    Ticket,
    TrendingUp,
    UserCircle,
    UserCog,
    Users,
    Video,
    Workflow,
    X,
    type LucideIcon,
} from 'lucide-react';
import {
    type KeyboardEvent,
    type ReactNode,
    useEffect,
    useRef,
    useState,
} from 'react';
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
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/*
 * Enterprise Sidebar Palette (strict blue & white)
 *   #0057C6  Primary blue
 *   #1E88E5  Secondary blue
 *   #0F2F5E  Primary text
 *   #6B8DB8  Muted text / icons
 *   #EAF2FD  Active background
 *   #F5F9FE  Expanded background
 *   #DCE8F8  Borders
 *   #FFFFFF  Sidebar background
 */

export type NavItem = {
    href: string;
    label: string;
    icon?: LucideIcon;
    show: boolean;
    exact?: boolean;
    match?: (path: string) => boolean;
    children?: NavItem[];
};

type SearchResultItem = {
    id: string;
    href: string;
    label: string;
    context: string;
    icon?: LucideIcon;
    isActive: boolean;
};

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function isItemCurrent(item: NavItem, path: string): boolean {
    if (item.match) {
        return item.match(path);
    }
    if (item.exact) {
        return path === item.href;
    }
    return path === item.href || path.startsWith(`${item.href}/`);
}

function isTreeActive(item: NavItem, path: string): boolean {
    if (isItemCurrent(item, path)) {
        return true;
    }
    return (
        item.children?.some((child) => child.show && isItemCurrent(child, path)) ??
        false
    );
}

function SidebarTooltip({
    label,
    enabled,
    children,
}: {
    label: string;
    enabled: boolean;
    children: ReactNode;
}) {
    if (!enabled) {
        return <>{children}</>;
    }

    return (
        <div className="group/tooltip relative flex w-full justify-center">
            {children}
            <div
                role="tooltip"
                className="pointer-events-none invisible absolute top-1/2 left-full z-[60] ml-2.5 -translate-y-1/2 rounded-md border border-[#DCE8F8] bg-[#0F2F5E] px-2.5 py-1.5 text-xs font-medium whitespace-nowrap text-white opacity-0 shadow-md transition-all duration-150 group-hover/tooltip:visible group-hover/tooltip:opacity-100 group-focus-within/tooltip:visible group-focus-within/tooltip:opacity-100"
            >
                {label}
            </div>
        </div>
    );
}

function SidebarBrand({
    collapsed,
    onToggleCollapse,
    onCloseMobile,
    onNavigate,
}: {
    collapsed: boolean;
    onToggleCollapse: () => void;
    onCloseMobile: () => void;
    onNavigate: () => void;
}) {
    return (
        <div
            className={cn(
                'relative flex h-[76px] shrink-0 items-center border-b border-[#DCE8F8] bg-white transition-all duration-200',
                collapsed ? 'justify-center px-2' : 'justify-between px-4',
            )}
        >
            <span
                className="absolute inset-x-0 top-0 h-[3px] bg-[#0057C6]"
                aria-hidden
            />

            <Link
                href="/dashboard"
                onClick={onNavigate}
                aria-label="AIT Technology Operation ERP Dashboard"
                className={cn(
                    'flex min-w-0 items-center gap-2.5 rounded-lg py-1 transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                    collapsed && 'justify-center',
                )}
            >
                <Logo markClassName="h-9" showWordmark={false} />
                {!collapsed && (
                    <div className="flex min-w-0 flex-col">
                        <span className="truncate text-[14.5px] leading-tight font-bold tracking-tight text-[#0F2F5E]">
                            AIT Technology
                        </span>
                        <span className="truncate text-[10.5px] font-semibold tracking-[0.06em] text-[#1E88E5] uppercase">
                            Operation ERP
                        </span>
                    </div>
                )}
            </Link>

            <Button
                variant="ghost"
                size="icon"
                className="size-8 shrink-0 rounded-lg text-[#6B8DB8] hover:bg-[#EAF2FD] hover:text-[#0057C6] lg:hidden"
                onClick={onCloseMobile}
                aria-label="Close navigation menu"
            >
                <X className="size-4.5" />
            </Button>

            <button
                type="button"
                onClick={onToggleCollapse}
                aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                title={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                className={cn(
                    'hidden size-7 shrink-0 items-center justify-center rounded-md border border-[#DCE8F8] bg-white text-[#6B8DB8] transition-colors hover:border-[#0057C6]/40 hover:bg-[#EAF2FD] hover:text-[#0057C6] focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none lg:flex',
                    collapsed &&
                    'absolute top-1/2 -right-3 z-20 size-6 -translate-y-1/2 rounded-full shadow-xs',
                )}
            >
                {collapsed ? (
                    <PanelLeftOpen className="size-3.5" aria-hidden />
                ) : (
                    <PanelLeftClose className="size-3.5" aria-hidden />
                )}
            </button>
        </div>
    );
}

function SidebarSearch({
    query,
    onChange,
    onClear,
    collapsed,
    onExpandAndFocus,
    inputRef,
    onKeyDown,
}: {
    query: string;
    onChange: (value: string) => void;
    onClear: () => void;
    collapsed: boolean;
    onExpandAndFocus: () => void;
    inputRef: React.RefObject<HTMLInputElement | null>;
    onKeyDown?: (event: KeyboardEvent<HTMLInputElement>) => void;
}) {
    if (collapsed) {
        return (
            <div className="flex justify-center border-b border-[#DCE8F8] px-2 py-2.5">
                <SidebarTooltip label="Search navigation" enabled>
                    <button
                        type="button"
                        onClick={onExpandAndFocus}
                        aria-label="Search navigation"
                        className="flex size-9 items-center justify-center rounded-[7px] border border-[#DCE8F8] bg-[#F5F9FE] text-[#6B8DB8] transition-colors hover:border-[#1E88E5]/50 hover:bg-[#EAF2FD] hover:text-[#0057C6] focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none"
                    >
                        <Search className="size-4" aria-hidden />
                    </button>
                </SidebarTooltip>
            </div>
        );
    }

    return (
        <div className="border-b border-[#DCE8F8] px-3 py-2.5">
            <div className="relative flex items-center">
                <Search
                    className="pointer-events-none absolute left-2.5 size-3.5 text-[#6B8DB8]"
                    aria-hidden
                />
                <input
                    ref={inputRef}
                    type="search"
                    value={query}
                    onChange={(event) => onChange(event.target.value)}
                    onKeyDown={onKeyDown}
                    placeholder="Filter navigation..."
                    aria-label="Filter navigation links"
                    className="h-8 w-full rounded-[7px] border border-[#DCE8F8] bg-[#F5F9FE] pr-7 pl-8 text-[12.5px] text-[#0F2F5E] placeholder-[#6B8DB8] transition-colors focus:border-[#0057C6] focus:bg-white focus:ring-2 focus:ring-[#1E88E5]/20 focus:outline-none [&::-webkit-search-cancel-button]:hidden"
                />
                {query.length > 0 && (
                    <button
                        type="button"
                        onClick={onClear}
                        aria-label="Clear navigation filter"
                        className="absolute right-1.5 flex size-5 items-center justify-center rounded text-[#6B8DB8] transition-colors hover:bg-[#EAF2FD] hover:text-[#0057C6] focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none"
                    >
                        <X className="size-3.5" aria-hidden />
                    </button>
                )}
            </div>
        </div>
    );
}

function NavLink({
    item,
    path,
    collapsed,
    onNavigate,
    onExpandSidebar,
}: {
    item: NavItem;
    path: string;
    collapsed: boolean;
    onNavigate?: () => void;
    onExpandSidebar?: () => void;
}) {
    const visibleChildren = item.children?.filter((c) => c.show) ?? [];
    const hasChildren = visibleChildren.length > 0;

    const isChildActive = (child: NavItem) => isItemCurrent(child, path);
    const hasActiveChild = hasChildren && visibleChildren.some(isChildActive);

    const [open, setOpen] = useState(hasActiveChild);
    const lastPathRef = useRef(path);

    useEffect(() => {
        if (lastPathRef.current !== path) {
            lastPathRef.current = path;
            if (hasActiveChild) {
                setOpen(true);
            }
        }
    }, [path, hasActiveChild]);

    const isParentCurrent = item.match
        ? item.match(path) && !hasActiveChild
        : !hasChildren
            ? isItemCurrent(item, path)
            : !hasActiveChild &&
            (path === item.href || path.startsWith(`${item.href}/`));

    const Icon = item.icon;

    if (collapsed) {
        if (hasChildren) {
            return (
                <SidebarTooltip label={item.label} enabled>
                    <button
                        type="button"
                        onClick={() => {
                            setOpen(true);
                            onExpandSidebar?.();
                        }}
                        aria-label={item.label}
                        className={cn(
                            'relative flex h-[38px] w-10 items-center justify-center rounded-[7px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                            isParentCurrent || hasActiveChild
                                ? 'bg-[#EAF2FD] text-[#0057C6]'
                                : 'text-[#6B8DB8] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                        )}
                    >
                        {(isParentCurrent || hasActiveChild) && (
                            <span
                                className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                                aria-hidden
                            />
                        )}
                        {Icon && (
                            <Icon
                                className="size-[18px] shrink-0"
                                strokeWidth={isParentCurrent || hasActiveChild ? 2.1 : 1.8}
                                aria-hidden
                            />
                        )}
                    </button>
                </SidebarTooltip>
            );
        }

        return (
            <SidebarTooltip label={item.label} enabled>
                <Link
                    href={item.href}
                    onClick={onNavigate}
                    aria-label={item.label}
                    aria-current={isParentCurrent ? 'page' : undefined}
                    className={cn(
                        'relative flex h-[38px] w-10 items-center justify-center rounded-[7px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                        isParentCurrent
                            ? 'bg-[#EAF2FD] text-[#0057C6]'
                            : 'text-[#6B8DB8] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                    )}
                >
                    {isParentCurrent && (
                        <span
                            className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                            aria-hidden
                        />
                    )}
                    {Icon && (
                        <Icon
                            className="size-[18px] shrink-0"
                            strokeWidth={isParentCurrent ? 2.1 : 1.8}
                            aria-hidden
                        />
                    )}
                </Link>
            </SidebarTooltip>
        );
    }

    if (!hasChildren) {
        return (
            <Link
                href={item.href}
                onClick={onNavigate}
                aria-current={isParentCurrent ? 'page' : undefined}
                className={cn(
                    'group relative flex h-[38px] items-center gap-2.5 rounded-[7px] px-3 text-[13px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                    isParentCurrent
                        ? 'bg-[#EAF2FD] font-semibold text-[#0057C6]'
                        : 'font-medium text-[#0F2F5E] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                )}
            >
                {isParentCurrent && (
                    <span
                        className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                        aria-hidden
                    />
                )}
                {Icon && (
                    <Icon
                        className={cn(
                            'size-[17px] shrink-0 transition-colors',
                            isParentCurrent
                                ? 'text-[#0057C6]'
                                : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                        )}
                        strokeWidth={isParentCurrent ? 2.1 : 1.8}
                        aria-hidden
                    />
                )}
                <span className="flex-1 truncate">{item.label}</span>
            </Link>
        );
    }

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-expanded={open}
                className={cn(
                    'group relative flex h-[38px] w-full items-center gap-2.5 rounded-[7px] px-3 text-[13px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                    isParentCurrent || hasActiveChild
                        ? 'bg-[#EAF2FD] font-semibold text-[#0057C6]'
                        : 'font-medium text-[#0F2F5E] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                )}
            >
                {(isParentCurrent || hasActiveChild) && (
                    <span
                        className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                        aria-hidden
                    />
                )}
                {Icon && (
                    <Icon
                        className={cn(
                            'size-[17px] shrink-0 transition-colors',
                            isParentCurrent || hasActiveChild
                                ? 'text-[#0057C6]'
                                : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                        )}
                        strokeWidth={isParentCurrent || hasActiveChild ? 2.1 : 1.8}
                        aria-hidden
                    />
                )}
                <span className="min-w-0 flex-1 truncate text-left">
                    {item.label}
                </span>
                <ChevronDown
                    className={cn(
                        'size-3.5 shrink-0 transition-transform duration-200',
                        open ? 'rotate-180' : '',
                        isParentCurrent || hasActiveChild || open
                            ? 'text-[#0057C6]'
                            : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                    )}
                    aria-hidden
                />
            </button>

            {open && (
                <div className="mt-0.5 ml-5 space-y-0.5 border-l border-[#DCE8F8] pl-2.5">
                    {visibleChildren.map((child) => {
                        const childActive = isChildActive(child);

                        return (
                            <Link
                                key={child.href}
                                href={child.href}
                                onClick={onNavigate}
                                aria-current={childActive ? 'page' : undefined}
                                className={cn(
                                    'group relative flex h-[35px] items-center gap-2 rounded-md px-2.5 text-[12.5px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                                    childActive
                                        ? 'bg-[#EAF2FD]/70 font-semibold text-[#0057C6]'
                                        : 'font-medium text-[#0F2F5E] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                                )}
                            >
                                <span
                                    className={cn(
                                        'size-1.5 shrink-0 rounded-full transition-colors',
                                        childActive
                                            ? 'bg-[#0057C6]'
                                            : 'bg-[#6B8DB8]/40 group-hover:bg-[#0057C6]/60',
                                    )}
                                    aria-hidden
                                />
                                <span className="flex-1 truncate">
                                    {child.label}
                                </span>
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
    collapsed,
    onNavigate,
    onExpandSidebar,
    defaultOpen = false,
}: {
    label: string;
    icon: LucideIcon;
    items: NavItem[];
    path: string;
    collapsed: boolean;
    onNavigate?: () => void;
    onExpandSidebar?: () => void;
    defaultOpen?: boolean;
}) {
    const visible = items.filter((item) => item.show);
    const isInSection = visible.some((item) => isTreeActive(item, path));
    const [open, setOpen] = useState(isInSection || defaultOpen);
    const lastPathRef = useRef(path);

    useEffect(() => {
        if (lastPathRef.current !== path) {
            lastPathRef.current = path;
            if (isInSection) {
                setOpen(true);
            }
        }
    }, [path, isInSection]);

    if (visible.length === 0) {
        return null;
    }

    if (collapsed) {
        return (
            <div className="flex justify-center">
                <SidebarTooltip label={label} enabled>
                    <button
                        type="button"
                        onClick={() => {
                            setOpen(true);
                            onExpandSidebar?.();
                        }}
                        aria-label={label}
                        className={cn(
                            'relative flex h-10 w-10 items-center justify-center rounded-[7px] transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                            isInSection
                                ? 'bg-[#EAF2FD] text-[#0057C6]'
                                : 'text-[#6B8DB8] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                        )}
                    >
                        {isInSection && (
                            <span
                                className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                                aria-hidden
                            />
                        )}
                        <Icon
                            className="size-[18px] shrink-0"
                            strokeWidth={isInSection ? 2.1 : 1.8}
                            aria-hidden
                        />
                    </button>
                </SidebarTooltip>
            </div>
        );
    }

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-expanded={open}
                className={cn(
                    'group relative flex h-10 w-full items-center gap-2.5 rounded-[7px] px-3 text-[13px] font-semibold transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                    isInSection
                        ? 'bg-[#EAF2FD] text-[#0057C6]'
                        : 'text-[#0F2F5E] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                )}
            >
                {isInSection && (
                    <span
                        className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                        aria-hidden
                    />
                )}
                <Icon
                    className={cn(
                        'size-[18px] shrink-0 transition-colors',
                        isInSection
                            ? 'text-[#0057C6]'
                            : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                    )}
                    strokeWidth={isInSection ? 2.1 : 1.85}
                    aria-hidden
                />
                <span className="flex-1 truncate text-left">{label}</span>
                <ChevronDown
                    className={cn(
                        'size-3.5 shrink-0 transition-transform duration-200',
                        open ? 'rotate-180' : '',
                        open || isInSection
                            ? 'text-[#0057C6]'
                            : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                    )}
                    aria-hidden
                />
            </button>

            {open && (
                <div className="mt-1 ml-4 space-y-0.5 border-l border-[#DCE8F8] pl-2.5">
                    {visible.map((item) => (
                        <NavLink
                            key={item.href}
                            item={item}
                            path={path}
                            collapsed={false}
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
    collapsed,
    onNavigate,
    onExpandSidebar,
}: {
    label?: string;
    items: NavItem[];
    path: string;
    collapsed: boolean;
    onNavigate?: () => void;
    onExpandSidebar?: () => void;
}) {
    const visible = items.filter((item) => item.show);

    if (visible.length === 0) {
        return null;
    }

    return (
        <div>
            {label && !collapsed && (
                <p className="mb-1.5 px-3 text-[11px] font-semibold tracking-[0.04em] text-[#6B8DB8]">
                    {label}
                </p>
            )}

            <div className={cn('space-y-0.5', collapsed && 'flex flex-col items-center')}>
                {visible.map((item) => (
                    <NavLink
                        key={item.href}
                        item={item}
                        path={path}
                        collapsed={collapsed}
                        onNavigate={onNavigate}
                        onExpandSidebar={onExpandSidebar}
                    />
                ))}
            </div>
        </div>
    );
}

function SidebarNav({
    path,
    collapsed,
    searchQuery,
    onClearSearch,
    onNavigate,
    onExpandSidebar,
    searchResultsRef,
}: {
    path: string;
    collapsed: boolean;
    searchQuery: string;
    onClearSearch: () => void;
    onNavigate?: () => void;
    onExpandSidebar: () => void;
    searchResultsRef: React.RefObject<HTMLDivElement | null>;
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
            href: '/me/employee',
            label: 'My Profile',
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
            href: '/hr/job-titles',
            label: 'Job Titles',
            icon: Briefcase,
            show: can('employees.view') || can('employees.manage_settings'),
            match: (p) => p.startsWith('/hr/job-titles'),
        },
        {
            href: '/leave',
            label: 'Leave',
            icon: CalendarDays,
            show: can('leave.view'),
            match: (p) => p.startsWith('/leave'),
            children: [
                { href: '/leave', label: 'Leave', show: true, exact: true },
                {
                    href: '/leave/types',
                    label: 'Leave types',
                    show:
                        can('leave.manage_types') ||
                        can('leave.manage_settings'),
                },
                {
                    href: '/leave/holidays',
                    label: 'Company holidays',
                    show:
                        can('leave.manage_types') ||
                        can('leave.manage_settings'),
                },
            ],
        },
        {
            href: '/attendance',
            label: 'Attendance',
            icon: Clock,
            show: can('attendance.view'),
            match: (p) => p.startsWith('/attendance'),
            children: [
                {
                    href: '/attendance',
                    label: 'Records',
                    show: true,
                    exact: true,
                },
                {
                    href: '/attendance/schedules',
                    label: 'Work schedules',
                    show:
                        can('attendance.manage_schedules') ||
                        can('attendance.manage_settings'),
                },
                {
                    href: '/attendance/corrections',
                    label: 'Correction requests',
                    show:
                        can('attendance.manage') ||
                        can('attendance.manage_settings'),
                },
                {
                    href: '/attendance/statuses',
                    label: 'Attendance statuses',
                    show:
                        can('attendance.manage_settings') ||
                        can('attendance.manage'),
                },
            ],
        },
        {
            href: '/performance',
            label: 'Performance',
            icon: Award,
            show: can('performance.view'),
            match: (p) => p.startsWith('/performance'),
            children: [
                {
                    href: '/performance',
                    label: 'Reviews',
                    show: can('performance.view'),
                    exact: true,
                },
                {
                    href: '/performance/me',
                    label: 'My performance',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/team',
                    label: 'My team',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/goals',
                    label: 'Goals',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/feedback',
                    label: 'Feedback',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/development',
                    label: 'Development',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/reports',
                    label: 'Reports',
                    show: can('performance.view'),
                },
                {
                    href: '/performance/cycles',
                    label: 'Cycles',
                    show:
                        can('performance.manage_settings') ||
                        can('performance.configure'),
                },
                {
                    href: '/performance/criteria',
                    label: 'Criteria',
                    show:
                        can('performance.manage_settings') ||
                        can('performance.configure'),
                },
            ],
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
            match: (p) => p.startsWith('/crm/leads'),
            children: [
                { href: '/crm/leads', label: 'All Leads', show: true, exact: true },
                { href: '/crm/leads/nurture', label: 'Nurture Queue', show: true },
                {
                    href: '/crm/leads/assignment',
                    label: 'Assignment & Capacity',
                    show:
                        can('crm_leads.manage') ||
                        can('crm_settings.manage') ||
                        can('crm_leads.edit'),
                },
                {
                    href: '/crm/leads/sources',
                    label: 'Lead Sources',
                    show: can('crm_leads.manage_settings'),
                },
                {
                    href: '/workflow/lead',
                    label: 'Workflow Rules',
                    show:
                        can('workflow.view') ||
                        can('crm_leads.manage_settings'),
                },
            ],
        },
        {
            href: '/crm/organizations',
            label: 'Organizations',
            icon: Building2,
            show: can('crm_organizations.view'),
            match: (p) => p.startsWith('/crm/organizations'),
            children: [
                {
                    href: '/crm/organizations',
                    label: 'All Organizations',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/organizations/types',
                    label: 'Organization Types',
                    show: can('crm_organizations.manage_settings'),
                },
                {
                    href: '/crm/organizations/industries',
                    label: 'Industries',
                    show: can('crm_organizations.manage_settings'),
                },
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
                {
                    href: '/crm/customers',
                    label: 'All Customers',
                    show: true,
                    exact: true,
                },
            ],
        },
        {
            href: '/crm/schools',
            label: 'Schools',
            icon: Building2,
            show: can('crm_customers.view'),
            match: (p) => p.startsWith('/crm/schools'),
            children: [
                {
                    href: '/crm/schools',
                    label: 'All Schools',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/schools/dashboard',
                    label: 'Executive Dashboard',
                    show: true,
                },
                { href: '/crm/schools/kyc', label: 'KYC Queue', show: true },
                {
                    href: '/crm/schools/stage-categories',
                    label: 'Stage Categories',
                    show: true,
                },
                {
                    href: '/crm/schools/stage-tasks',
                    label: 'Stage Tasks',
                    show: true,
                },
                {
                    href: '/crm/schools/checklist-templates',
                    label: 'Checklist Templates',
                    show: true,
                },
                {
                    href: '/crm/schools/document-types',
                    label: 'Required Documents',
                    show:
                        can('crm_customers.manage_settings') ||
                        can('crm_customers.update'),
                },
                {
                    href: '/crm/schools/types',
                    label: 'School Types',
                    show:
                        can('crm_customers.manage_settings') ||
                        can('crm_customers.update'),
                },
            ],
        },
        {
            href: '/crm/opportunities',
            label: 'Opportunities',
            icon: FolderKanban,
            show: can('crm_opportunities.view'),
            match: (p) => p.startsWith('/crm/opportunities'),
            children: [
                {
                    href: '/crm/opportunities',
                    label: 'All Opportunities',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/opportunities/board',
                    label: 'Kanban Board',
                    show: true,
                },
                {
                    href: '/crm/opportunities/stages',
                    label: 'Pipeline Stages',
                    show: can('crm_opportunities.manage_settings'),
                },
                {
                    href: '/crm/opportunities/lost-reasons',
                    label: 'Closed Lost Reasons',
                    show: can('crm_opportunities.manage_settings'),
                },
            ],
        },
        {
            href: '/crm/products',
            label: 'Products Catalog',
            icon: Package,
            show: can('crm_settings.view') || can('crm_opportunities.view'),
            match: (p) => p.startsWith('/crm/products'),
            children: [
                {
                    href: '/crm/products',
                    label: 'All Products',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/products/types',
                    label: 'Product Types',
                    show: true,
                },
                {
                    href: '/crm/products/tiers',
                    label: 'Product Tiers',
                    show: true,
                },
            ],
        },
        {
            href: '/crm/activities',
            label: 'Activities',
            icon: CalendarDays,
            show: can('crm_activities.view'),
            match: (p) => p.startsWith('/crm/activities'),
            children: [
                {
                    href: '/crm/activities',
                    label: 'All Activities',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/activities/types',
                    label: 'Activity Types',
                    show: can('crm_activities.manage_settings'),
                },
            ],
        },
        {
            href: '/crm/settings/follow-ups',
            label: 'CRM settings',
            icon: Settings,
            show: can('crm_settings.view') || can('crm_settings.manage'),
            match: (p) => p.startsWith('/crm/settings/'),
            children: [
                {
                    href: '/crm/settings/follow-ups',
                    label: 'Follow-Up Rules',
                    show: true,
                },
                {
                    href: '/crm/settings/custom-fields',
                    label: 'Custom Fields',
                    show: true,
                },
                {
                    href: '/crm/settings/pipeline-stages',
                    label: 'Pipeline Stages',
                    show: true,
                },
            ],
        },
        {
            href: '/crm/campaigns',
            label: 'Campaigns',
            icon: Megaphone,
            show: can('crm_campaigns.view'),
            match: (p) =>
                p.startsWith('/crm/campaigns') || p.startsWith('/crm/segments'),
            children: [
                {
                    href: '/crm/campaigns',
                    label: 'All Campaigns',
                    show: true,
                    exact: true,
                },
                {
                    href: '/crm/segments',
                    label: 'Audience Segments',
                    show: can('crm_segments.view'),
                },
                {
                    href: '/crm/campaigns/types',
                    label: 'Campaign Types',
                    show: can('crm_campaigns.manage_settings'),
                },
                {
                    href: '/crm/campaigns/statuses',
                    label: 'Campaign Statuses',
                    show: can('crm_campaigns.manage_settings'),
                },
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
            match: (p) =>
                p.startsWith('/projects') || p.startsWith('/workflow/project'),
            children: [
                {
                    href: '/projects',
                    label: 'All Projects',
                    show: true,
                    exact: true,
                },
                {
                    href: '/projects/risk-categories',
                    label: 'Risk Categories',
                    show:
                        can('projects.manage_settings') ||
                        can('projects.manage_risks'),
                },
                {
                    href: '/workflow/project',
                    label: 'Workflow Rules',
                    show: can('workflow.view'),
                },
            ],
        },
        {
            href: '/tasks',
            label: 'Task & Deadline',
            icon: ListChecks,
            show: can('tasks.view'),
            match: (p) =>
                p.startsWith('/tasks') || p.startsWith('/workflow/task'),
            children: [
                { href: '/tasks', label: 'All Tasks', show: true, exact: true },
                { href: '/timesheets', label: 'Timesheets', show: true },
                {
                    href: '/tasks/priorities',
                    label: 'Priorities',
                    show: can('tasks.manage_settings'),
                },
                {
                    href: '/workflow/task',
                    label: 'Workflow Rules',
                    show: can('workflow.view'),
                },
            ],
        },
        {
            href: '/tickets',
            label: 'Tickets',
            icon: Ticket,
            show: can('tickets.view') || can('bpo_tickets.view') || can('bpo_tickets.view_all') || can('bpo_tickets.manage'),
            match: (p) => p.startsWith('/tickets'),
            children: [
                {
                    href: '/tickets',
                    label: 'All Tickets',
                    show: true,
                    exact: true,
                },
                {
                    href: '/tickets/analytics',
                    label: 'Analytics',
                    show: can('tickets.view'),
                },
                {
                    href: '/tickets/types',
                    label: 'Ticket Types',
                    show: can('tickets.manage_types'),
                },
                {
                    href: '/tickets/categories',
                    label: 'Categories',
                    show: can('tickets.manage_types'),
                },
                {
                    href: '/tickets/priorities',
                    label: 'Priorities',
                    show: can('tickets.manage_types'),
                },
                {
                    href: '/tickets/severities',
                    label: 'Severities',
                    show: can('tickets.manage_types'),
                },
                {
                    href: '/tickets/statuses',
                    label: 'Statuses',
                    show:
                        can('workflow.view') || can('tickets.manage_types'),
                },
                {
                    href: '/tickets/settings',
                    label: 'Settings',
                    show: can('tickets.manage_types'),
                },
            ],
        },
        {
            href: '/weekly-plans',
            label: 'Weekly Planning',
            icon: CalendarRange,
            show: can('weekly_plans.view'),
            match: (p) => p.startsWith('/weekly-plans'),
            children: [
                {
                    href: '/weekly-plans',
                    label: 'All plans',
                    show: true,
                    exact: true,
                },
                {
                    href: '/weekly-plans/my-week',
                    label: 'My week',
                    show: true,
                },
                {
                    href: '/weekly-plans/review',
                    label: 'Awaiting review',
                    show: true,
                },
                {
                    href: '/weekly-plans/rollup',
                    label: 'Week rollup',
                    show: true,
                },
                {
                    href: '/weekly-plans/commitment-statuses',
                    label: 'Commitment statuses',
                    show: can('weekly_plans.manage_settings'),
                },
            ],
        },
        {
            href: '/documents',
            label: 'Documents',
            icon: FileText,
            show: can('documents.view'),
            match: (p) =>
                p === '/documents' || p.startsWith('/documents/'),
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

    const inventory: NavItem[] = [
        {
            href: '/inventory/items',
            label: 'Items',
            icon: Package,
            show: can('inventory.items_view') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/items'),
        },
        {
            href: '/inventory/categories',
            label: 'Categories',
            icon: Tags,
            show: can('inventory.categories_view') || can('inventory.categories_manage') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/categories'),
        },
        {
            href: '/inventory/warehouses',
            label: 'Warehouses',
            icon: Building2,
            show: can('inventory.warehouses_view') || can('inventory.warehouses_manage') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/warehouses'),
        },
        {
            href: '/inventory/material-requests',
            label: 'Material Requests',
            icon: ClipboardList,
            show: can('inventory.requests_view') || can('inventory.requests_create') || can('inventory.requests_approve') || can('inventory.requests_issue') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/material-requests'),
        },
        {
            href: '/inventory/transfers',
            label: 'Stock Transfers',
            icon: Share2,
            show: can('inventory.transfers_view') || can('inventory.transfers_create') || can('inventory.transfers_dispatch') || can('inventory.transfers_receive') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/transfers'),
        },
        {
            href: '/inventory/assignments',
            label: 'Assignments',
            icon: UserCog,
            show: can('inventory.assignments_view') || can('inventory.assignments_manage') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/assignments'),
        },
        {
            href: '/inventory/maintenance',
            label: 'Maintenance',
            icon: Server,
            show: can('inventory.maintenance_view') || can('inventory.maintenance_manage') || permissions.length === 0,
            match: (p) => p.startsWith('/inventory/maintenance'),
        },
        {
            href: '/inventory/status-workflows',
            label: 'Status Workflows',
            icon: Workflow,
            show: true,
            match: (p) => p.startsWith('/inventory/status-workflows'),
        },
    ];

    const reportLinks = [
        { slug: 'daily-operations', label: 'Daily operations report', show: true },
        { slug: 'weekly-department', label: 'Weekly department report', show: true },
        { slug: 'monthly-management', label: 'Monthly management report', show: true },
        { slug: 'planned-vs-actual', label: 'Planned vs actual', show: true },
        { slug: 'weekly-project', label: 'Project progress & milestones', show: can('projects.view') },
        { slug: 'task-completion', label: 'Task completion & workload', show: can('tasks.view') },
        { slug: 'tickets', label: 'Tickets & BPO Service Desk', show: can('tickets.view') },
        { slug: 'timesheet-compliance', label: 'Timesheet & utilization', show: can('timesheets.view') },
        { slug: 'document-compliance', label: 'Document compliance', show: can('documents.view') },
        { slug: 'meeting-actions', label: 'Meeting actions', show: can('meetings.view') },
        { slug: 'crm-pipeline', label: 'CRM & sales analytics', show: can('crm_opportunities.view') },
        { slug: 'hr-summary', label: 'HR & performance summary', show: (can('reports.view_hr') && can('employees.view')) || can('performance.view') },
        { slug: 'weekly-project', label: 'Weekly project report', show: can('projects.view') },
        { slug: 'task-completion', label: 'Task completion', show: can('tasks.view') },
        { slug: 'overdue-work', label: 'Overdue work', show: true },
        { slug: 'tickets', label: 'Tickets', show: can('tickets.view') },
        { slug: 'bpo-service-desk', label: 'BPO service desk', show: can('tickets.view') },
        { slug: 'timesheet-compliance', label: 'Timesheet & utilization', show: can('timesheets.view') },
        { slug: 'document-compliance', label: 'Document compliance', show: can('documents.view') },
        { slug: 'employee-workload', label: 'Employee workload', show: true },
        { slug: 'meeting-actions', label: 'Meeting actions', show: can('meetings.view') },
        { slug: 'planned-vs-actual', label: 'Planned vs actual', show: true },
        { slug: 'project-milestones', label: 'Project milestones', show: can('projects.view') },
        { slug: 'crm-pipeline', label: 'CRM pipeline', show: can('crm_opportunities.view') },
        { slug: 'crm-campaign-roi', label: 'Campaign ROI', show: can('crm_campaigns.view') },
        { slug: 'crm-customer-health', label: 'Customer health scorecard', show: can('crm_customers.view') },
        { slug: 'crm-service-renewals', label: 'Service contract renewals', show: can('crm_customers.view') },
        { slug: 'school-report', label: 'School report', show: can('crm_customers.view') },
        { slug: 'hr-summary', label: 'HR summary', show: can('reports.view_hr') && can('employees.view') },
        { slug: 'performance-reviews', label: 'Performance reviews', show: can('performance.view') },
    ];

    const reportMatchMap: Record<string, (p: string) => boolean> = {
        'weekly-project': (p) => p === '/reports/weekly-project' || p === '/reports/project-milestones',
        'task-completion': (p) => p === '/reports/task-completion' || p === '/reports/overdue-work' || p === '/reports/employee-workload',
        'tickets': (p) => p === '/reports/tickets' || p === '/reports/bpo-service-desk',
        'timesheet-compliance': (p) => p === '/reports/timesheet-compliance' || p === '/reports/timesheet-hours-utilization',
        'crm-pipeline': (p) => p.startsWith('/reports/crm-') || p === '/reports/school-report',
        'hr-summary': (p) => p === '/reports/hr-summary' || p === '/reports/performance-reviews',
    };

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
            match: reportMatchMap[l.slug],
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
            match: (p) =>
                p === '/settings/system' || p === '/settings/system/general',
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

    const procurement: NavItem[] = [
        {
            href: '/procurement/requisitions',
            label: 'Purchase Requisitions',
            icon: ClipboardList,
            show: can('procurement_requisitions.view'),
            match: (p: string) => p.startsWith('/procurement/requisitions'),
        },
        {
            href: '/procurement/orders',
            label: 'Purchase Orders',
            icon: Package,
            show: can('procurement_orders.view'),
            match: (p: string) => p.startsWith('/procurement/orders'),
        },
        {
            href: '/procurement/receipts',
            label: 'Goods Receipts (GRN)',
            icon: ListChecks,
            show: can('procurement_orders.view'),
            match: (p: string) => p.startsWith('/procurement/receipts'),
        },
        {
            href: '/finance/vendors',
            label: 'Vendors',
            icon: Briefcase,
            show: can('procurement_orders.view') || can('finance_payables.view'),
            match: (p: string) => p.startsWith('/finance/vendors'),
        },
    ];

    const finance: NavItem[] = [
        {
            href: '/finance/invoices',
            label: 'Receivables & Billing',
            icon: FileText,
            show:
                can('finance_invoices.view') ||
                can('finance_invoices.create') ||
                can('finance_tenders.view'),
            match: (p: string) =>
                p.startsWith('/finance/invoices') ||
                p.startsWith('/finance/tenders') ||
                p.startsWith('/finance/recurring-billing') ||
                p.startsWith('/finance/time-billing'),
            children: [
                {
                    href: '/finance/invoices',
                    label: 'Customer Invoices',
                    show: can('finance_invoices.view'),
                    match: (p: string) => p.startsWith('/finance/invoices'),
                },
                {
                    href: '/finance/tenders',
                    label: 'Won Tenders',
                    show: can('finance_tenders.view'),
                    match: (p: string) => p.startsWith('/finance/tenders'),
                },
                {
                    href: '/finance/recurring-billing',
                    label: 'Recurring Billing',
                    show: can('finance_invoices.view'),
                    match: (p: string) => p.startsWith('/finance/recurring-billing'),
                },
                {
                    href: '/finance/time-billing',
                    label: 'Time Billing',
                    show: can('finance_invoices.create'),
                    match: (p: string) => p.startsWith('/finance/time-billing'),
                },
            ],
        },
        {
            href: '/finance/bills',
            label: 'Payables & Expenses',
            icon: Receipt,
            show:
                can('finance_payables.view') ||
                can('finance_expenses.view') ||
                can('finance_settings.view'),
            match: (p: string) =>
                p.startsWith('/finance/bills') ||
                p.startsWith('/finance/expenses') ||
                p.startsWith('/finance/expense-categories'),
            children: [
                {
                    href: '/finance/bills',
                    label: 'Vendor Bills',
                    show: can('finance_payables.view'),
                    match: (p: string) => p.startsWith('/finance/bills'),
                },
                {
                    href: '/finance/expenses',
                    label: 'Employee Expenses',
                    show: can('finance_expenses.view'),
                    match: (p: string) => p.startsWith('/finance/expenses'),
                },
                {
                    href: '/finance/expense-categories',
                    label: 'Expense Categories',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/expense-categories'),
                },
            ],
        },
        {
            href: '/finance/journals',
            label: 'Accounting & Banking',
            icon: BookOpen,
            show: can('finance_accounts.view') || can('finance_settings.view'),
            match: (p: string) =>
                p.startsWith('/finance/journals') ||
                p.startsWith('/finance/accounts') ||
                p.startsWith('/finance/bank-accounts') ||
                p.startsWith('/finance/reconciliations') ||
                p.startsWith('/finance/cash-flow'),
            children: [
                {
                    href: '/finance/journals',
                    label: 'General Ledger',
                    show: can('finance_accounts.view'),
                    match: (p: string) => p.startsWith('/finance/journals'),
                },
                {
                    href: '/finance/accounts',
                    label: 'Chart of Accounts',
                    show: can('finance_accounts.view'),
                    match: (p: string) => p.startsWith('/finance/accounts'),
                },
                {
                    href: '/finance/bank-accounts',
                    label: 'Bank & Reconciliation',
                    show: can('finance_settings.view') || can('finance_accounts.view'),
                    match: (p: string) =>
                        p.startsWith('/finance/bank-accounts') ||
                        p.startsWith('/finance/reconciliations'),
                },
                {
                    href: '/finance/cash-flow',
                    label: 'Cash Flow',
                    show: can('finance_accounts.view'),
                    match: (p: string) => p.startsWith('/finance/cash-flow'),
                },
            ],
        },
        {
            href: '/finance/budgets',
            label: 'Budgets & Targets',
            icon: TrendingUp,
            show: can('finance_settings.view'),
            match: (p: string) =>
                p.startsWith('/finance/budgets') ||
                p.startsWith('/finance/revenue-targets') ||
                p.startsWith('/finance/cost-centers'),
            children: [
                {
                    href: '/finance/budgets',
                    label: 'Budgets',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/budgets'),
                },
                {
                    href: '/finance/revenue-targets',
                    label: 'Revenue Targets',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/revenue-targets'),
                },
                {
                    href: '/finance/cost-centers',
                    label: 'Cost Centers',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/cost-centers'),
                },
            ],
        },
        {
            href: '/finance/tax-rules',
            label: 'Tax & Compliance',
            icon: Percent,
            show: can('finance_settings.view'),
            match: (p: string) =>
                p.startsWith('/finance/tax-rules') ||
                p.startsWith('/finance/tax-rates') ||
                p.startsWith('/finance/tax-types'),
            children: [
                {
                    href: '/finance/tax-rules',
                    label: 'Tax Rules & Liability',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/tax-rules'),
                },
                {
                    href: '/finance/tax-rates',
                    label: 'Tax Rates',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/tax-rates'),
                },
                {
                    href: '/finance/tax-types',
                    label: 'Tax Types',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/tax-types'),
                },
            ],
        },
        {
            href: '/finance/fiscal-periods',
            label: 'Setup & Cutover',
            icon: Settings,
            show: can('finance_settings.view'),
            match: (p: string) =>
                p.startsWith('/finance/fiscal-periods') ||
                p.startsWith('/finance/migration-import'),
            children: [
                {
                    href: '/finance/fiscal-periods',
                    label: 'Fiscal Years & Periods',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/fiscal-periods'),
                },
                {
                    href: '/finance/migration-import',
                    label: 'Legacy Import & Cutover',
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/migration-import'),
                },
            ],
        },
    ];

    const normalizedQuery = searchQuery.trim().toLowerCase();
    const isSearching = !collapsed && normalizedQuery.length > 0;

    const searchResults: SearchResultItem[] = (() => {
        if (!isSearching) {
            return [];
        }

        const results: SearchResultItem[] = [];
        const sections: { label: string; items: NavItem[]; show?: boolean }[] = [
            { label: 'Workspace', items: primary, show: true },
            { label: 'HR', items: hr, show: hr.some((i) => i.show) },
            { label: 'CRM', items: crm, show: crm.some((i) => i.show) },
            { label: 'Audit & Compliance', items: audit, show: audit.some((i) => i.show) },
            { label: 'Operations', items: operations, show: operations.some((i) => i.show) },
            { label: 'Inventory', items: inventory, show: inventory.some((i) => i.show) },
            {
                label: 'Reports',
                items: reports,
                show: can('reports.view') && reports.some((i) => i.show),
            },
            { label: 'Procurement', items: procurement, show: procurement.some((i) => i.show) },
            { label: 'Finance', items: finance, show: finance.some((i) => i.show) },
            { label: 'Access Management', items: access, show: access.some((i) => i.show) },
            {
                label: 'System Settings',
                items: systemSettings,
                show: can('system_settings.view') || can('notifications.manage'),
            },
        ];

        for (const section of sections) {
            if (!section.show) {
                continue;
            }
            for (const item of section.items) {
                if (!item.show) {
                    continue;
                }

                const visibleChildren = item.children?.filter((c) => c.show) ?? [];
                const parentMatches =
                    item.label.toLowerCase().includes(normalizedQuery) ||
                    section.label.toLowerCase().includes(normalizedQuery);

                if (visibleChildren.length === 0) {
                    if (parentMatches) {
                        results.push({
                            id: `${section.label}::${item.href}`,
                            href: item.href,
                            label: item.label,
                            context: section.label,
                            icon: item.icon,
                            isActive: isItemCurrent(item, path),
                        });
                    }
                    continue;
                }

                for (const child of visibleChildren) {
                    const childMatches =
                        parentMatches ||
                        child.label.toLowerCase().includes(normalizedQuery);
                    if (childMatches) {
                        results.push({
                            id: `${section.label}::${item.label}::${child.href}`,
                            href: child.href,
                            label: child.label,
                            context: `${section.label} › ${item.label}`,
                            icon: item.icon,
                            isActive: isItemCurrent(child, path),
                        });
                    }
                }
            }
        }

        return results;
    })();

    const modules: {
        key: string;
        label: string;
        icon: LucideIcon;
        items: NavItem[];
        show: boolean;
    }[] = [
            {
                key: 'hr',
                label: 'HR',
                icon: CalendarDays,
                items: hr,
                show: hr.some((i) => i.show),
            },
            {
                key: 'crm',
                label: 'CRM',
                icon: Target,
                items: crm,
                show: crm.some((i) => i.show),
            },
            {
                key: 'audit',
                label: 'Audit & Compliance',
                icon: ShieldCheck,
                items: audit,
                show: audit.some((i) => i.show),
            },
            {
                key: 'operations',
                label: 'Operations',
                icon: FolderKanban,
                items: operations,
                show: operations.some((i) => i.show),
            },
            {
                key: 'inventory',
                label: 'Inventory',
                icon: Package,
                items: inventory,
                show: inventory.some((i) => i.show),
            },
            {
                key: 'reports',
                label: 'Reports',
                icon: BarChart3,
                items: reports,
                show: can('reports.view') && reports.some((i) => i.show),
            },
            {
                key: 'procurement',
                label: 'Procurement',
                icon: ShoppingCart,
                items: procurement,
                show: procurement.some((i) => i.show),
            },
            {
                key: 'finance',
                label: 'Finance',
                icon: Landmark,
                items: finance,
                show: finance.some((i) => i.show),
            },
            {
                key: 'audit',
                label: 'Audit & Compliance',
                icon: ShieldCheck,
                items: audit,
                show: audit.some((i) => i.show),
            },
            {
                key: 'access',
                label: 'Access Management',
                icon: KeyRound,
                items: access,
                show: access.some((i) => i.show),
            },
            {
                key: 'system',
                label: 'System Settings',
                icon: Settings,
                items: systemSettings,
                show: can('system_settings.view') || can('notifications.manage'),
            },
        ];
    [
        {
            key: 'hr',
            label: 'HR',
            icon: CalendarDays,
            items: hr,
            show: hr.some((i) => i.show),
        },
        {
            key: 'crm',
            label: 'CRM',
            icon: Target,
            items: crm,
            show: crm.some((i) => i.show),
        },
        {
            key: 'audit',
            label: 'Audit & Compliance',
            icon: ShieldCheck,
            items: audit,
            show: audit.some((i) => i.show),
        },
        {
            key: 'operations',
            label: 'Operations',
            icon: FolderKanban,
            items: operations,
            show: operations.some((i) => i.show),
        },
        {
            key: 'reports',
            label: 'Reports',
            icon: BarChart3,
            items: reports,
            show: can('reports.view') && reports.some((i) => i.show),
        },
        {
            key: 'access',
            label: 'Access Management',
            icon: KeyRound,
            items: access,
            show: access.some((i) => i.show),
        },
        {
            key: 'finance',
            label: 'Finance',
            icon: Landmark,
            items: [
                {
                    href: '/finance/invoices',
                    label: 'Invoices',
                    icon: FileText,
                    show: can('finance_invoices.view'),
                    match: (p: string) => p.startsWith('/finance/invoices'),
                },
                {
                    href: '/finance/time-billing',
                    label: 'Time Billing',
                    icon: Clock,
                    show: can('finance_invoices.create'),
                    match: (p: string) => p.startsWith('/finance/time-billing'),
                },
                {
                    href: '/finance/bills',
                    label: 'Vendor Bills',
                    icon: ClipboardList,
                    show: can('finance_payables.view'),
                    match: (p: string) => p.startsWith('/finance/bills'),
                },
                {
                    href: '/finance/vendors',
                    label: 'Vendors',
                    icon: Briefcase,
                    show: can('finance_payables.view'),
                    match: (p: string) => p.startsWith('/finance/vendors'),
                },
                {
                    href: '/finance/expenses',
                    label: 'Expenses',
                    icon: Receipt,
                    show: can('finance_expenses.view'),
                    match: (p: string) => p.startsWith('/finance/expenses'),
                },
                {
                    href: '/finance/journals',
                    label: 'General Ledger',
                    icon: BookOpen,
                    show: can('finance_accounts.view'),
                    match: (p: string) => p.startsWith('/finance/journals'),
                },
                {
                    href: '/finance/bank-accounts',
                    label: 'Bank Accounts',
                    icon: Landmark,
                    show: can('finance_settings.view') || can('finance_accounts.view'),
                    match: (p: string) =>
                        p.startsWith('/finance/bank-accounts') || p.startsWith('/finance/reconciliations'),
                },
                {
                    href: '/finance/accounts',
                    label: 'Chart of Accounts',
                    icon: Landmark,
                    show: can('finance_accounts.view'),
                    match: (p: string) => p.startsWith('/finance/accounts'),
                },
                {
                    href: '/finance/tax-rates',
                    label: 'Tax Rates',
                    icon: Percent,
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/tax-rates'),
                },
                {
                    href: '/finance/tax-types',
                    label: 'Tax Types',
                    icon: Sliders,
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/tax-types'),
                },
                {
                    href: '/finance/fiscal-periods',
                    label: 'Fiscal Periods',
                    icon: CalendarRange,
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/fiscal-periods'),
                },
                {
                    href: '/finance/cost-centers',
                    label: 'Cost Centers',
                    icon: Building2,
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/cost-centers'),
                },
                {
                    href: '/finance/expense-categories',
                    label: 'Expense Categories',
                    icon: ListChecks,
                    show: can('finance_settings.view'),
                    match: (p: string) => p.startsWith('/finance/expense-categories'),
                },
            ],
            show:
                can('finance_invoices.view') ||
                can('finance_payables.view') ||
                can('finance_expenses.view') ||
                can('finance_accounts.view') ||
                can('finance_settings.view'),
        },
        {
            key: 'system',
            label: 'System Settings',
            icon: Settings,
            items: systemSettings,
            show: can('system_settings.view') || can('notifications.manage'),
        },
    ];

    const visibleModules = modules.filter((m) => m.show);

    if (isSearching) {
        return (
            <nav
                className="no-scrollbar flex flex-1 flex-col overflow-x-hidden overflow-y-auto px-3 py-3"
                aria-label="Filtered navigation"
            >
                <div
                    ref={searchResultsRef}
                    className="space-y-1"
                    role="region"
                    aria-label="Search results"
                >
                    <p className="px-2 pb-1 text-[11px] font-semibold text-[#6B8DB8]">
                        {searchResults.length}{' '}
                        {searchResults.length === 1 ? 'result' : 'results'}
                    </p>

                    {searchResults.length === 0 ? (
                        <div className="rounded-lg border border-[#DCE8F8] bg-[#F5F9FE] px-3 py-5 text-center">
                            <p className="text-[13px] font-semibold text-[#0F2F5E]">
                                No matching pages
                            </p>
                            <p className="mt-1 text-xs text-[#6B8DB8]">
                                Try another keyword or clear the filter.
                            </p>
                            <button
                                type="button"
                                onClick={onClearSearch}
                                className="mt-3 inline-flex items-center rounded-md border border-[#DCE8F8] bg-white px-2.5 py-1 text-xs font-medium text-[#0057C6] transition-colors hover:bg-[#EAF2FD] focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none"
                            >
                                Clear filter
                            </button>
                        </div>
                    ) : (
                        searchResults.map((result) => {
                            const Icon = result.icon;
                            return (
                                <Link
                                    key={result.id}
                                    href={result.href}
                                    onClick={() => {
                                        onClearSearch();
                                        onNavigate?.();
                                    }}
                                    aria-current={result.isActive ? 'page' : undefined}
                                    className={cn(
                                        'group relative flex items-center gap-2.5 rounded-[7px] px-3 py-2 transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                                        result.isActive
                                            ? 'bg-[#EAF2FD] text-[#0057C6]'
                                            : 'text-[#0F2F5E] hover:bg-[#F5F9FE] hover:text-[#0057C6]',
                                    )}
                                >
                                    {result.isActive && (
                                        <span
                                            className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[#0057C6]"
                                            aria-hidden
                                        />
                                    )}
                                    {Icon && (
                                        <Icon
                                            className={cn(
                                                'size-4 shrink-0',
                                                result.isActive
                                                    ? 'text-[#0057C6]'
                                                    : 'text-[#6B8DB8] group-hover:text-[#0057C6]',
                                            )}
                                            aria-hidden
                                        />
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span
                                            className={cn(
                                                'block truncate text-[13px]',
                                                result.isActive
                                                    ? 'font-semibold'
                                                    : 'font-medium',
                                            )}
                                        >
                                            {result.label}
                                        </span>
                                        <span className="block truncate text-[11px] text-[#6B8DB8]">
                                            {result.context}
                                        </span>
                                    </span>
                                </Link>
                            );
                        })
                    )}
                </div>
            </nav>
        );
    }

    return (
        <nav
            className={cn(
                'no-scrollbar flex flex-1 flex-col overflow-x-hidden overflow-y-auto py-3',
                collapsed ? 'px-2' : 'px-3',
            )}
            aria-label="Main"
        >
            <NavGroup
                label="Workspace"
                items={primary}
                path={path}
                collapsed={collapsed}
                onNavigate={onNavigate}
                onExpandSidebar={onExpandSidebar}
            />

            {visibleModules.length > 0 && (
                <div className="my-2.5 border-t border-[#DCE8F8]" />
            )}

            <div className="space-y-1">
                {visibleModules.map((mod) => (
                    <CollapsibleNav
                        key={mod.key}
                        label={mod.label}
                        icon={mod.icon}
                        items={mod.items}
                        path={path}
                        collapsed={collapsed}
                        onNavigate={onNavigate}
                        onExpandSidebar={onExpandSidebar}
                    />
                ))}
            </div>
        </nav>
    );
}

function SidebarUser({
    collapsed,
    onNavigate,
}: {
    collapsed: boolean;
    onNavigate?: () => void;
}) {
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user;

    if (!user) {
        return null;
    }

    return (
        <div
            className={cn(
                'shrink-0 border-t border-[#DCE8F8] bg-[#F5F9FE]',
                collapsed ? 'p-2' : 'p-2.5',
            )}
        >
            <DropdownMenu>
                <SidebarTooltip label={`${user.name} (${user.email})`} enabled={collapsed}>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            aria-label="Account menu"
                            className={cn(
                                'flex w-full items-center rounded-[7px] text-left transition-colors hover:bg-[#EAF2FD] focus-visible:ring-2 focus-visible:ring-[#1E88E5] focus-visible:outline-none',
                                collapsed ? 'justify-center p-1.5' : 'gap-2.5 p-1.5',
                            )}
                        >
                            <Avatar className="size-8 shrink-0 rounded-md ring-1 ring-[#0057C6]/20">
                                <AvatarFallback className="rounded-md bg-[#0057C6] text-xs font-bold text-white">
                                    {initials(user.name)}
                                </AvatarFallback>
                            </Avatar>

                            {!collapsed && (
                                <>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[13px] font-semibold text-[#0F2F5E]">
                                            {user.name}
                                        </span>
                                        <span className="block truncate text-[11.5px] text-[#6B8DB8]">
                                            {user.email}
                                        </span>
                                    </span>

                                    <ChevronsUpDown
                                        className="size-4 shrink-0 text-[#6B8DB8]"
                                        aria-hidden
                                    />
                                </>
                            )}
                        </button>
                    </DropdownMenuTrigger>
                </SidebarTooltip>

                <DropdownMenuContent
                    side={collapsed ? 'right' : 'top'}
                    align={collapsed ? 'end' : 'start'}
                    className="w-60 border-[#DCE8F8] bg-white"
                >
                    <DropdownMenuLabel className="text-xs font-medium text-[#6B8DB8]">
                        {user.email}
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onSelect={() => {
                            onNavigate?.();
                            router.visit('/profile');
                        }}
                    >
                        <UserCircle />
                        Profile
                    </DropdownMenuItem>

                    <DropdownMenuSeparator />

                    <DropdownMenuItem
                        onSelect={() => {
                            onNavigate?.();
                            router.post('/logout');
                        }}
                    >
                        <LogOut />
                        Log out
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

export default function AppSidebar({
    path,
    mobileOpen,
    onCloseMobile,
    collapsed,
    onToggleCollapse,
    onExpandSidebar,
}: {
    path: string;
    mobileOpen: boolean;
    onCloseMobile: () => void;
    collapsed: boolean;
    onToggleCollapse: () => void;
    onExpandSidebar: () => void;
}) {
    const [searchQuery, setSearchQuery] = useState('');
    const searchInputRef = useRef<HTMLInputElement | null>(null);
    const searchResultsRef = useRef<HTMLDivElement | null>(null);

    // Collapsed mode only applies on desktop, never in the mobile drawer.
    const effectiveCollapsed = collapsed && !mobileOpen;

    const handleExpandAndFocusSearch = () => {
        onExpandSidebar();
        requestAnimationFrame(() => {
            searchInputRef.current?.focus();
        });
    };

    const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Escape') {
            setSearchQuery('');
            return;
        }
        if (event.key === 'ArrowDown') {
            const firstLink =
                searchResultsRef.current?.querySelector<HTMLAnchorElement>('a');
            if (firstLink) {
                event.preventDefault();
                firstLink.focus();
            }
        }
    };

    return (
        <>
            {mobileOpen && (
                <button
                    type="button"
                    className="fixed inset-0 z-40 bg-[#0F2F5E]/35 backdrop-blur-xs lg:hidden"
                    aria-label="Close navigation"
                    onClick={onCloseMobile}
                />
            )}

            <aside
                aria-label="Primary navigation"
                className={cn(
                    'fixed inset-y-0 left-0 z-50 flex h-dvh max-h-dvh flex-col border-r border-[#DCE8F8] bg-white shadow-[2px_0_12px_rgba(0,87,198,0.05)] transition-[width,transform] duration-200 ease-in-out lg:translate-x-0',
                    mobileOpen ? 'translate-x-0' : '-translate-x-full',
                    effectiveCollapsed ? 'w-[264px] lg:w-[72px]' : 'w-[264px]',
                )}
            >
                <SidebarBrand
                    collapsed={effectiveCollapsed}
                    onToggleCollapse={onToggleCollapse}
                    onCloseMobile={onCloseMobile}
                    onNavigate={onCloseMobile}
                />

                <SidebarSearch
                    query={searchQuery}
                    onChange={setSearchQuery}
                    onClear={() => {
                        setSearchQuery('');
                        searchInputRef.current?.focus();
                    }}
                    collapsed={effectiveCollapsed}
                    onExpandAndFocus={handleExpandAndFocusSearch}
                    inputRef={searchInputRef}
                    onKeyDown={handleSearchKeyDown}
                />

                <SidebarNav
                    path={path}
                    collapsed={effectiveCollapsed}
                    searchQuery={searchQuery}
                    onClearSearch={() => setSearchQuery('')}
                    onNavigate={onCloseMobile}
                    onExpandSidebar={onExpandSidebar}
                    searchResultsRef={searchResultsRef}
                />

                <SidebarUser
                    collapsed={effectiveCollapsed}
                    onNavigate={onCloseMobile}
                />
            </aside>
        </>
    );
}

