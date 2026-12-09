import { Link, usePage } from '@inertiajs/react';
import { cn } from '../../lib/utils';
import type { SharedProps } from '../../types';

export type SubnavItem = {
    label: string;
    href: string;
    exact?: boolean;
    show?: boolean;
    matchPrefixes?: string[];
};

export type ModuleName =
    | 'leads'
    | 'organizations'
    | 'customers'
    | 'schools'
    | 'opportunities'
    | 'activities'
    | 'crm-settings'
    | 'crm_settings'
    | 'tickets'
    | 'tasks'
    | 'projects'
    | 'inventory'
    | 'access'
    | 'system'
    | 'system_settings'
    | 'system-settings'
    | 'leave'
    | 'attendance'
    | 'performance'
    | 'campaigns'
    | 'crm_campaigns'
    | 'segments'
    | 'weekly_plans'
    | 'weekly-plans';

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
                { label: 'Nurture Queue', href: '/crm/leads/nurture' },
                { label: 'Import', href: '/crm/leads/import', show: can('crm_leads.import') },
                { label: 'Assignment & Capacity', href: '/crm/leads/assignment', show: can('crm_leads.manage') || can('crm_settings.manage') || can('crm_leads.edit') },
                { label: 'Lead Sources', href: '/crm/leads/sources', show: can('crm_leads.manage_settings') },
                // { label: 'Lead Statuses', href: '/crm/leads/statuses', show: can('crm_leads.manage_settings') },
                { label: 'Workflow Rules', href: '/workflow/lead', show: can('workflow.view') || can('crm_leads.manage_settings') },
            ];
        case 'organizations':
            return [
                { label: 'All Organizations', href: '/crm/organizations', exact: true },
                { label: 'Organization Types', href: '/crm/organizations/types', show: can('crm_organizations.manage_settings') },
                { label: 'Industries', href: '/crm/organizations/industries', show: can('crm_organizations.manage_settings') },
            ];
        case 'customers':
            return [
                { label: 'All Customers', href: '/crm/customers', exact: true },
                // { label: 'Account Statuses', href: '/crm/customers/statuses', show: can('crm_customers.manage_settings') },
                // { label: 'Document Categories', href: '/crm/customers/document-categories', show: can('crm_customers.manage_settings') },
            ];
        case 'schools':
            return [
                { label: 'Overview', href: '/crm/schools/dashboard' },
                { label: 'Directory', href: '/crm/schools', exact: true },
                { label: 'KYC & Verification', href: '/crm/schools/kyc' },
                {
                    label: 'Settings',
                    href: '/crm/schools/stage-tasks',
                    show: can('crm_customers.manage_settings') || can('crm_customers.update'),
                    matchPrefixes: [
                        '/crm/schools/stage-tasks',
                        '/crm/schools/stage-categories',
                        '/crm/schools/checklist-templates',
                        '/crm/schools/types',
                        '/crm/schools/document-types',
                    ],
                },
            ];
        case 'opportunities':
            return [
                { label: 'All Opportunities', href: '/crm/opportunities', exact: true },
                { label: 'Kanban Board', href: '/crm/opportunities/board' },
                { label: 'Pipeline Stages', href: '/crm/opportunities/stages', show: can('crm_opportunities.manage_settings') },
                { label: 'Closed Lost Reasons', href: '/crm/opportunities/lost-reasons', show: can('crm_opportunities.manage_settings') },
                {
                    label: 'Products Catalog',
                    href: '/crm/products',
                    show: can('crm_settings.view') || can('crm_opportunities.view'),
                },
                {
                    label: 'Product Types',
                    href: '/crm/products/types',
                    show: can('crm_opportunities.manage_settings') || can('crm_settings.manage') || can('system_settings.update'),
                },
                {
                    label: 'Product Tiers',
                    href: '/crm/products/tiers',
                    show: can('crm_opportunities.manage_settings') || can('crm_settings.manage') || can('system_settings.update'),
                },
            ];
        case 'activities':
            return [
                { label: 'All Activities', href: '/crm/activities', exact: true },
                { label: 'Activity Types', href: '/crm/activities/types', show: can('crm_activities.manage_settings') },
                // { label: 'Activity Statuses', href: '/crm/activities/statuses', show: can('crm_activities.manage_settings') },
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
                { label: 'Analytics', href: '/tickets/analytics', show: can('tickets.view') },
                { label: 'Ticket Types', href: '/tickets/types', show: can('tickets.manage_types') },
                { label: 'Categories', href: '/tickets/categories', show: can('tickets.manage_types') },
                { label: 'Priorities', href: '/tickets/priorities', show: can('tickets.manage_types') },
                { label: 'Severities', href: '/tickets/severities', show: can('tickets.manage_types') },
                { label: 'Statuses', href: '/tickets/statuses', show: can('workflow.view') || can('tickets.manage_types') },
                { label: 'Settings', href: '/tickets/settings', show: can('tickets.manage_types') },
            ];
        case 'tasks':
            return [
                { label: 'All Tasks', href: '/tasks', exact: true },
                { label: 'Weekly Timesheets', href: '/timesheets' },
                { label: 'Categories & Weights', href: '/tasks/categories', show: can('tasks.manage_settings') },
                { label: 'Priorities', href: '/tasks/priorities', show: can('tasks.manage_settings') },
                { label: 'Workflow Rules', href: '/workflow/task', show: can('workflow.view') },
            ];
        case 'projects':
            return [
                { label: 'All Projects', href: '/projects', exact: true },
                { label: 'Risk Categories', href: '/projects/risk-categories', show: can('projects.manage_settings') || can('projects.manage_risks') },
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
                { label: 'Leave types', href: '/leave/types', show: can('leave.manage_types') || can('leave.manage_settings') },
                { label: 'Company holidays', href: '/leave/holidays', show: can('leave.manage_types') || can('leave.manage_settings') },
            ];
        case 'attendance':
            return [
                { label: 'Records', href: '/attendance', exact: true },
                { label: 'Work schedules', href: '/attendance/schedules', show: can('attendance.manage_schedules') || can('attendance.manage_settings') },
                { label: 'Correction requests', href: '/attendance/corrections', show: can('attendance.manage') || can('attendance.manage_settings') },
                { label: 'Attendance statuses', href: '/attendance/statuses', show: can('attendance.manage_settings') || can('attendance.manage') },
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
                { label: 'Cycles', href: '/performance/cycles', show: can('performance.manage_settings') || can('performance.configure') },
                { label: 'Criteria', href: '/performance/criteria', show: can('performance.manage_settings') || can('performance.configure') },
            ];
        case 'campaigns':
        case 'crm_campaigns':
        case 'segments':
            return [
                { label: 'All Campaigns', href: '/crm/campaigns', exact: true },
                { label: 'Audience Segments', href: '/crm/segments', show: can('crm_segments.view') },
                { label: 'Campaign Types', href: '/crm/campaigns/types', show: can('crm_campaigns.manage_settings') },
                { label: 'Campaign Statuses', href: '/crm/campaigns/statuses', show: can('crm_campaigns.manage_settings') },
            ];
        case 'weekly_plans':
        case 'weekly-plans':
            return [
                { label: 'All plans', href: '/weekly-plans', exact: true },
                { label: 'My week', href: '/weekly-plans/my-week' },
                { label: 'Awaiting review', href: '/weekly-plans/review' },
                { label: 'Week rollup', href: '/weekly-plans/rollup' },
                { label: 'Commitment statuses', href: '/weekly-plans/commitment-statuses', show: can('weekly_plans.manage_settings') },
            ];
        case 'inventory':
            return [
                { label: 'Items', href: '/inventory/items', exact: true },
                { label: 'Categories', href: '/inventory/categories', exact: true },
                { label: 'Warehouses', href: '/inventory/warehouses', exact: true },
                { label: 'Material Requests', href: '/inventory/material-requests', exact: true },
                { label: 'Stock Transfers', href: '/inventory/transfers', exact: true },
                { label: 'Assignments', href: '/inventory/assignments', exact: true },
                { label: 'Status Workflows', href: '/inventory/status-workflows', exact: true },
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
                'no-scrollbar mb-6 flex w-full max-w-full items-stretch overflow-x-auto border border-border bg-card shadow-2xs lg:hidden',
                className,
            )}
        >
            {navItems.map((item) => {
                const active = item.matchPrefixes
                    ? item.matchPrefixes.some((prefix) => currentPath === prefix || currentPath.startsWith(prefix + '/'))
                    : item.exact
                        ? currentPath === item.href
                        : currentPath === item.href || currentPath.startsWith(item.href + '/');

                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'flex shrink-0 items-center border-b-[3px] px-4 py-2.5 text-sm whitespace-nowrap transition-colors duration-150',
                            active
                                ? 'border-primary bg-primary/5 font-bold text-primary'
                                : 'border-transparent font-medium text-muted-foreground hover:bg-secondary/60 hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
