import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    Briefcase,
    Building2,
    CalendarDays,
    ChevronDown,
    ChevronRight,
    FolderKanban,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Menu,
    Plus,
    Search,
    Target,
    Ticket,
    UserCircle,
} from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import CommandPalette from '@/components/common/command-palette';
import ToastContainer from '@/components/common/toast-container';
import AppSidebar from '@/components/layout/app-sidebar';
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

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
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
    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);

    useEffect(() => {
        try {
            const saved = window.localStorage.getItem('erp.sidebar.collapsed');
            if (saved === 'true') {
                setSidebarCollapsed(true);
            }
        } catch {
            // Ignore storage access errors in restricted environments.
        }
    }, []);

    const updateSidebarCollapsed = (next: boolean) => {
        setSidebarCollapsed(next);
        try {
            window.localStorage.setItem('erp.sidebar.collapsed', String(next));
        } catch {
            // Ignore storage access errors in restricted environments.
        }
    };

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
        <div className="min-h-screen bg-background print:min-h-0 print:bg-white">
            <div className="print:hidden">
                <AppSidebar
                    path={path}
                    mobileOpen={mobileOpen}
                    onCloseMobile={() => setMobileOpen(false)}
                    collapsed={sidebarCollapsed}
                    onToggleCollapse={() => updateSidebarCollapsed(!sidebarCollapsed)}
                    onExpandSidebar={() => updateSidebarCollapsed(false)}
                />
            </div>

            <div
                className={cn(
                    'flex min-h-screen flex-col transition-[padding] duration-200 ease-in-out print:min-h-0 print:pl-0',
                    sidebarCollapsed ? 'lg:pl-[72px]' : 'lg:pl-[264px]',
                )}
            >
                <header className="sticky top-0 z-30 flex h-20 shrink-0 items-center justify-between gap-3 border-b border-border bg-card/95 px-4 backdrop-blur-md shadow-xs sm:px-8 print:hidden">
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

                <main className="flex-1 px-4 pt-6 pb-10 sm:px-8 print:p-0">
                    {children}
                </main>

                <footer className="px-4 pb-6 sm:px-8 print:hidden">
                    <p className="text-center text-xs text-muted-foreground">
                        Powered by AIT Technology
                    </p>
                </footer>

                <div className="print:hidden">
                    <ToastContainer />
                </div>
            </div>
        </div>
    );
}
