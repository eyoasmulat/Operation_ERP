import type { ReactNode } from 'react';
import AccessShell from '@/components/access/access-shell';
import PerformanceNav, { type PerformanceSection } from '@/components/performance/performance-nav';
import type { Crumb } from '@/components/common/detail-header';

type Props = {
    title: string;
    description?: string;
    actions?: ReactNode;
    /** Last part of the breadcrumb ("HR / Performance / Reviews"). Defaults to the title. */
    crumb?: string;
    /** Extra crumbs between "Performance" and the last one (e.g. Cycles). */
    trail?: Crumb[];
    /** Highlights this pill and shows the section navigation. Leave out on pages that have no navigation (forms, details). */
    section?: PerformanceSection;
    children: ReactNode;
};

/** Page frame for every Performance page: breadcrumbs, heading, actions and (optionally) the pill navigation. */
export default function PerformancePage({ title, description, actions, crumb, trail = [], section, children }: Props) {
    return (
        <AccessShell
            title={title}
            description={description}
            actions={actions}
            breadcrumbs={[{ label: 'HR' }, { label: 'Performance', href: '/performance' }, ...trail, { label: crumb ?? title }]}
        >
            {section && <PerformanceNav current={section} />}
            {children}
        </AccessShell>
    );
}
