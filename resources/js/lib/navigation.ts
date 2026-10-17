export type NavItem = {
    label: string;
    href: string;
    enabled: boolean;
};

export type NavGroup = { title: string; items: NavItem[] };

export const navigation: NavGroup[] = [
    {
        title: 'Main',
        items: [{ label: 'Dashboard', href: '/dashboard', enabled: true }],
    },
    {
        title: 'CRM',
        items: [
            { label: 'Leads', href: '/crm/leads', enabled: false },
            { label: 'Contacts', href: '/crm/contacts', enabled: false },
            { label: 'Customers', href: '/crm/customers', enabled: false },
            { label: 'Opportunities', href: '/crm/opportunities', enabled: false },
        ],
    },
    {
        title: 'Operations',
        items: [
            { label: 'Employees', href: '/employees', enabled: false },
            { label: 'Projects', href: '/projects', enabled: false },
            { label: 'Tasks', href: '/tasks', enabled: false },
            { label: 'Tickets', href: '/tickets', enabled: false },
            { label: 'Weekly Plans', href: '/weekly-plans', enabled: false },
            { label: 'Reports', href: '/reports', enabled: false },
        ],
    },
];