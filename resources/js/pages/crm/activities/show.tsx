import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ArchiveButton from '../../../components/crm/archive-button';
import DefinitionList from '../../../components/crm/definition-list';
import SectionCard from '../../../components/crm/section-card';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';

type Person = { id: number; name: string } | null;
type RelatedOption = { id: number; label: string };

type Activity = {
    id: number;
    number: string;
    type: string;
    subject: string;
    body?: string | null;
    status: string;
    outcome?: string | null;
    location?: string | null;
    duration_minutes?: number | null;
    related_type: string;
    related_id: number;
    owner?: Person;
    assigned_to?: Person;
    participants?: Person[];
};

type Props = {
    activity: Activity;
    relatedOptions: Record<string, RelatedOption[]>;
    times: { due: string | null; completed: string | null };
};

function relatedHref(type: string, id: number): string {
    const segment = ({
        lead: 'leads',
        contact: 'contacts',
        organization: 'organizations',
        customer: 'customers',
        opportunity: 'opportunities',
    } as Record<string, string>)[type] ?? 'activities';

    return `/crm/${segment}/${id}`;
}

export default function ActivitiesShow({ activity, relatedOptions, times }: Props) {
    const relatedLabel =
        (relatedOptions[activity.related_type] ?? []).find((item) => item.id === activity.related_id)?.label ??
        `${activity.related_type} #${activity.related_id}`;
    const isOpen = activity.status === 'open';

    return (
        <>
            <Head title={activity.number} />
            <PageHeader
                title={activity.subject}
                description={activity.number}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <ButtonLink href="/crm/activities" variant="secondary">
                            Back
                        </ButtonLink>
                        <ButtonLink href={`/crm/activities/${activity.id}/edit`} variant="secondary">
                            Edit
                        </ButtonLink>
                        {isOpen && (
                            <Button type="button" onClick={() => router.post(`/crm/activities/${activity.id}/complete`)}>
                                Mark completed
                            </Button>
                        )}
                        <ArchiveButton href={`/crm/activities/${activity.id}`} />
                    </div>
                }
            />
            <FlashMessage />
            <SectionCard title="Details">
                <DefinitionList
                    items={[
                        {
                            label: 'Type',
                            value: String(activity.type).replaceAll('_', ' '),
                        },
                        {
                            label: 'Status',
                            value: <StatusBadge status={activity.status} label={activity.status.replaceAll('_', ' ')} />,
                        },
                        {
                            label: 'Related to',
                            value: (
                                <Link className="text-indigo-700 hover:underline" href={relatedHref(activity.related_type, activity.related_id)}>
                                    {relatedLabel}
                                </Link>
                            ),
                        },
                        { label: 'Due', value: times.due },
                        { label: 'Completed', value: times.completed },
                        { label: 'Owner', value: activity.owner?.name },
                        { label: 'Assignee', value: activity.assigned_to?.name },
                        { label: 'Outcome', value: activity.outcome?.replaceAll('_', ' ') },
                        { label: 'Location', value: activity.location },
                        {
                            label: 'Duration',
                            value: activity.duration_minutes != null ? `${activity.duration_minutes} min` : null,
                        },
                        {
                            label: 'Participants',
                            value:
                                (activity.participants ?? []).length > 0
                                    ? (activity.participants ?? []).map((person) => person?.name).filter(Boolean).join(', ')
                                    : null,
                        },
                    ]}
                />
                {activity.body && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{activity.body}</p>}
            </SectionCard>
        </>
    );
}

ActivitiesShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
