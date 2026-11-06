import { Link, usePage } from '@inertiajs/react';
import { cn } from '../../lib/utils';
import type { SharedProps } from '../../types';

export type SubnavItem = {
    label: string;
    href: string;
    exact?: boolean;
    show?: boolean;
};

export type ModuleName =
    | 'leads'
    | 'organizations'
    | 'customers'
    | 'opportunities'
    | 'activities'
    | 'crm-settings'
    | 'crm_settings'
    | 'tickets'
    | 'tasks'
    | 'projects'
    | 'access'
    | 'system'
    | 'system_settings'
    | 'system-settings'
    | 'leave'
    | 'attendance'
    | 'performance'
    | 'campaigns'
    | 'crm_campaigns'
    | 'segments';

type Props = {
    items?: SubnavItem[];
    module?: ModuleName;
    className?: string;
};

export function getModuleSubnav(module: ModuleName, can: (permission: string) => boolean): SubnavItem[] {
    switch (module) {
        case 'leads':
            return [
                { label: 'All Leads', href: '/crm/leads', exact: true },
                { label: 'Lead Sources', href: '/crm/leads/sources' },
                { label: 'Lead Statuses', href: '/crm/leads/statuses' },
            ];
        case 'organizations':
            return [
                { label: 'All Organizations', href: '/crm/organizations', exact: true },
                { label: 'Organization Types', href: '/crm/organizations/types' },
                { label: 'Industries', href: '/crm/organizations/industries' },
            ];
        case 'customers':
            return [
                { label: 'All Customers', href: '/crm/customers', exact: true },
                { label: 'Account Statuses', href: '/crm/customers/statuses' },
                { label: 'Document Categories', href: '/crm/customers/document-categories' },
            ];
        case 'opportunities':
            return [
                { label: 'All Opportunities', href: '/crm/opportunities', exact: true },
                { label: 'Kanban Board', href: '/crm/opportunities/board' },
                { label: 'Pipeline Stages', href: '/crm/opportunities/stages' },
                { label: 'Closed Lost Reasons', href: '/crm/opportunities/lost-reasons' },
                {
                    label: 'Products Catalog',
                    href: '/crm/products',
                    show: can('crm_settings.view') || can('crm_opportunities.view'),
                },
            ];
        case 'activities':
            return [
                { label: 'All Activities', href: '/crm/activities', exact: true },
                { label: 'Activity Types', href: '/crm/activities/types' },
                { label: 'Activity Statuses', href: '/crm/activities/statuses' },
            ];
        case 'crm-settings':
        case 'crm_settings':
            return [
                { label: 'Follow-Up Rules', href: '/crm/settings/follow-ups' },
                { label: 'Custom Fields', href: '/crm/settings/custom-fields' },
                { label: 'Pipeline Stages', href: '/crm/settings/pipeline-stages' },
            ];
        case 'tickets':
            return [
                { label: 'All Tickets', href: '/tickets', exact: true },
                { label: 'Ticket Types', href: '/tickets/types' },
                { label: 'Ticket Kinds', href: '/tickets/kinds' },
            ];
        case 'tasks':
            return [
                { label: 'All Tasks', href: '/tasks', exact: true },
                { label: 'Priorities', href: '/tasks/priorities' },
                { label: 'Workflow Rules', href: '/workflow/task', show: can('workflow.view') },
            ];
        case 'projects':
            return [
                { label: 'All Projects', href: '/projects', exact: true },
                { label: 'Risk Categories', href: '/projects/risk-categories' },
                { label: 'Workflow Rules', href: '/workflow/project', show: can('workflow.view') },
            ];
        case 'access':
            return [
                {
                    label: 'User access',
                    href: '/access/users',
                    show: can('roles.assign') || can('access_grants.view') || can('access_grants.manage'),
                },
                { label: 'Roles & Permissions', href: '/access/roles', show: can('roles.view') },
                { label: 'User Accounts', href: '/accounts', show: can('accounts.view') },
                { label: 'Cross-department', href: '/access/cross-unit', show: can('access_sharing.manage') },
                { label: 'Workflows', href: '/workflow/task', show: can('workflow.view') },
            ];
        case 'system':
        case 'system_settings':
        case 'system-settings':
            return [
                { label: 'General', href: '/settings/system/general', exact: true },
                { label: 'Sign-in & sessions', href: '/settings/system/security' },
                { label: 'Reference numbers', href: '/settings/system/numbering' },
                { label: 'File uploads', href: '/settings/system/uploads' },
                { label: 'Business documents', href: '/settings/system/documents' },
                { label: 'Tasks & deadlines', href: '/settings/system/tasks' },
                { label: 'Projects', href: '/settings/system/projects' },
                { label: 'Tickets', href: '/settings/system/tickets' },
                { label: 'Weekly planning', href: '/settings/system/weekly_plans' },
                { label: 'Leave', href: '/settings/system/leave' },
                { label: 'Performance reviews', href: '/settings/system/performance' },
                { label: 'CRM', href: '/settings/system/crm' },
                { label: 'Reminder timing', href: '/settings/system/reminders' },
                { label: 'System status', href: '/settings/system/status' },
                { label: 'Notification rules', href: '/notifications/settings', show: can('notifications.manage') },
            ];
        case 'leave':
            return [
                { label: 'Leave', href: '/leave', exact: true },
                { label: 'Leave types', href: '/leave/types' },
                { label: 'Company holidays', href: '/leave/holidays' },
            ];
        case 'attendance':
            return [
                { label: 'Records', href: '/attendance', exact: true },
                { label: 'Work schedules', href: '/attendance/schedules', show: can('attendance.manage_schedules') },
                { label: 'Correction requests', href: '/attendance/corrections' },
            ];
        case 'performance':
            return [
                { label: 'Reviews', href: '/performance', exact: true, show: can('performance.view') },
                { label: 'My performance', href: '/performance/me' },
                { label: 'My team', href: '/performance/team' },
                { label: 'Goals', href: '/performance/goals' },
                { label: 'Feedback', href: '/performance/feedback' },
                { label: 'Development', href: '/performance/development' },
                { label: 'Reports', href: '/performance/reports', show: can('performance.view') },
                { label: 'Cycles', href: '/performance/cycles', show: can('performance.configure') },
                { label: 'Criteria', href: '/performance/criteria', show: can('performance.configure') },
            ];
        case 'campaigns':
        case 'crm_campaigns':
        case 'segments':
            return [
                { label: 'All Campaigns', href: '/crm/campaigns', exact: true },
                { label: 'Audience Segments', href: '/crm/segments', show: can('crm_segments.view') },
                { label: 'Campaign Types', href: '/crm/campaigns/types' },
                { label: 'Campaign Statuses', href: '/crm/campaigns/statuses' },
            ];
        default:
            return [];
    }
}

export default function ModuleSubnav({ items, module, className }: Props) {
    const page = usePage<SharedProps>();
    const currentPath = page.url.split('?')[0];
    const permissions = page.props.auth?.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const navItems = (items ?? (module ? getModuleSubnav(module, can) : [])).filter(
        (item) => item.show ?? true,
    );

    if (navItems.length === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Module sub-navigation"
            className={cn(
                'no-scrollbar mb-6 inline-flex max-w-full flex-wrap items-center gap-1.5 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-2xs lg:hidden',
                className,
            )}
        >
            {navItems.map((item) => {
                const active = item.exact
                    ? currentPath === item.href
                    : currentPath === item.href || currentPath.startsWith(item.href + '/');

                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'flex items-center gap-2 rounded-[10px] px-3.5 py-1.5 text-sm whitespace-nowrap transition-all duration-150',
                            active
                                ? 'border border-[#BED6F7] bg-(--ait-card-header-well) font-bold text-primary shadow-xs'
                                : 'border border-transparent font-medium text-[#4A607F] hover:bg-[#EEF4FB] hover:text-foreground',
                        )}
                    >
                        {active && <span className="size-1.5 rounded-full bg-primary" aria-hidden />}
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
