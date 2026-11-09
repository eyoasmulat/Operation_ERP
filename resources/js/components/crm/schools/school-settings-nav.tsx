import { Link } from '@inertiajs/react';

type TabKey = 'tasks' | 'categories' | 'templates' | 'documents' | 'types';

export default function SchoolSettingsNav({ current }: { current: TabKey }) {
    const tabs: { key: TabKey; label: string; href: string; description: string }[] = [
        {
            key: 'tasks',
            label: 'Checklist Tasks',
            href: '/crm/schools/stage-tasks',
            description: 'Implementation tasks per onboarding stage',
        },
        {
            key: 'categories',
            label: 'Stage Categories',
            href: '/crm/schools/stage-categories',
            description: '8-stage pipeline sequence & configuration',
        },
        {
            key: 'templates',
            label: 'Stages & Sync Engine',
            href: '/crm/schools/checklist-templates',
            description: 'Sync templates & default stage setups',
        },
        {
            key: 'documents',
            label: 'Required Documents',
            href: '/crm/schools/document-types',
            description: 'KYC & accreditation document types',
        },
        {
            key: 'types',
            label: 'School Types',
            href: '/crm/schools/types',
            description: 'Institutional categories & curriculums',
        },
    ];

    return (
        <div className="mb-6 rounded-2xl border border-border bg-card p-2 shadow-2xs">
            <div className="flex flex-wrap items-center gap-1.5">
                {tabs.map((tab) => {
                    const active = tab.key === current;
                    return (
                        <Link
                            key={tab.key}
                            href={tab.href}
                            className={`rounded-xl px-3.5 py-2 text-xs font-semibold transition-all ${
                                active
                                    ? 'bg-primary text-primary-foreground shadow-2xs'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                            title={tab.description}
                        >
                            {tab.label}
                        </Link>
                    );
                })}
            </div>
        </div>
    );
}
