
export type NavLeaf = {
    label: string;
    href: string;
    enabled: boolean;
};

export type NavParent = {
    label: string;
    /** Used to highlight/open the dropdown when the current URL starts with it. */
    basePath: string;
    enabled: boolean;
    children: NavLeaf[];
};

export type NavItem = NavLeaf | NavParent;

export type NavGroup = {
    title: string;
    items: NavItem[];
};

export function isNavParent(item: NavItem): item is NavParent {
    return 'children' in item;
}

export const navigation: NavGroup[] = [
    {
        title: 'Main',
        items: [
            {
                label: 'Dashboard',
                href: '/dashboard',
                enabled: true,
            },
            {
                label: 'CRM',
                basePath: '/crm',
                enabled: true,
                children: [
                    {
                        label: 'Leads',
                        href: '/crm/leads',
                        enabled: true,
                    },
                    {
                        label: 'Organizations',
                        href: '/crm/organizations',
                        enabled: true,
                    },
                    {
                        label: 'Contacts',
                        href: '/crm/contacts',
                        enabled: true,
                    },
                    {
                        label: 'Customers',
                        href: '/crm/customers',
                        enabled: true,
                    },
                    {
                        label: 'Opportunities',
                        href: '/crm/opportunities',
                        enabled: true,
                    },
                    {
                        label: 'Activities',
                        href: '/crm/activities',
                        enabled: true,
                    },
                    {
                        label: 'Custom fields',
                        href: '/crm/settings/custom-fields',
                        enabled: true,
                    },
                    {
                        label: 'Pipeline stages',
                        href: '/crm/settings/pipeline-stages',
                        enabled: true,
                    },
                ],
            },
        ],
    },
    {
        title: 'HR',
        items: [
            {
                label: 'Employees',
                href: '/employees',
                enabled: true,
            },
            {
                label: 'Organization Units',
                href: '/organizational-units',
                enabled: true,
            },
            {
                label: 'Payroll',
                basePath: '/hr/payroll',
                enabled: true,
                children: [
                    {
                        label: 'Employee Salaries',
                        href: '/hr/payroll/employee-salaries',
                        enabled: true,
                    },
                ],
            },
        ],
    },
    {
        title: 'Operations',
        items: [
            {
                label: 'Documents',
                basePath: '/documents',
                enabled: true,
                children: [
                    {
                        label: 'Document Library',
                        href: '/documents',
                        enabled: true,
                    },
                    {
                        label: 'Document Types & Categories',
                        href: '/documents/taxonomy',
                        enabled: true,
                    },
                ],
            },
            {
                label: 'Projects',
                href: '/projects',
                enabled: true,
            },
            {
                label: 'Tasks',
                href: '/tasks',
                enabled: true,
            },
            {
                label: 'Tickets',
                href: '/tickets',
                enabled: true,
            },
            {
                label: 'Weekly Plans',
                href: '/weekly-plans',
                enabled: true,
            },
            {
                label: 'Reports',
                href: '/reports',
                enabled: true,
            },
        ],
    },
];
