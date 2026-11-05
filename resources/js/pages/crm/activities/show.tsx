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

type ExternalAttendee = {
    id: number;
    attendee_name?: string | null;
    attendee_email?: string | null;
    attendee_phone?: string | null;
    attendance_status: string;
};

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
    starts_at?: string | null;
    ends_at?: string | null;
    meeting_mode?: string | null;
    meeting_url?: string | null;
    agenda?: string | null;
    related_type: string;
    related_id: number;
    owner?: Person;
    assigned_to?: Person;
    performed_by?: Person;
    participants?: Person[];
    external_attendees?: ExternalAttendee[];
    host_meeting?: { id: number; meeting_number: string; title: string } | null;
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
                                <Link className="text-primary hover:underline" href={relatedHref(activity.related_type, activity.related_id)}>
                                    {relatedLabel}
                                </Link>
                            ),
                        },
                        { label: 'Due', value: times.due },
                        { label: 'Completed', value: times.completed },
                        { label: 'Performed By', value: activity.performed_by?.name },
                        { label: 'Owner', value: activity.owner?.name },
                        { label: 'Assignee', value: activity.assigned_to?.name },
                        { label: 'Outcome', value: activity.outcome?.replaceAll('_', ' ') },
                        { label: 'Mode', value: activity.meeting_mode ? String(activity.meeting_mode).replaceAll('_', ' ') : null },
                        {
                            label: 'Meeting Link',
                            value: activity.meeting_url ? (
                                <a href={activity.meeting_url} target="_blank" rel="noreferrer" className="text-primary underline">
                                    Join Meeting
                                </a>
                            ) : null,
                        },
                        { label: 'Location', value: activity.location },
                        {
                            label: 'Host ERP Meeting',
                            value: activity.host_meeting ? (
                                <Link href={`/meetings/${activity.host_meeting.id}`} className="text-primary hover:underline">
                                    {activity.host_meeting.title} ({activity.host_meeting.meeting_number})
                                </Link>
                            ) : null,
                        },
                        {
                            label: 'Duration',
                            value: activity.duration_minutes != null ? `${activity.duration_minutes} min` : null,
                        },
                        {
                            label: 'Internal Team',
                            value:
                                (activity.participants ?? []).length > 0
                                    ? (activity.participants ?? []).map((person) => person?.name).filter(Boolean).join(', ')
                                    : null,
                        },
                    ]}
                />
                {activity.agenda && (
                    <div className="mt-4 rounded-lg border border-border p-3 bg-muted/20">
                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Agenda</h4>
                        <p className="whitespace-pre-line text-sm text-foreground">{activity.agenda}</p>
                    </div>
                )}
                {activity.body && (
                    <div className="mt-4">
                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Notes & Discussion</h4>
                        <p className="whitespace-pre-line text-sm text-foreground">{activity.body}</p>
                    </div>
                )}
                {(activity.external_attendees ?? []).length > 0 && (
                    <div className="mt-6 border-t border-border pt-4">
                        <h4 className="text-sm font-semibold text-foreground mb-3">External Client / Lead Attendees</h4>
                        <div className="divide-y divide-border rounded-lg border border-border overflow-hidden">
                            {activity.external_attendees?.map((att) => (
                                <div key={att.id} className="p-3 bg-card flex items-center justify-between text-sm">
                                    <div>
                                        <p className="font-medium text-foreground">{att.attendee_name || 'Unnamed Attendee'}</p>
                                        <p className="text-xs text-muted-foreground">{att.attendee_email} {att.attendee_phone && `• ${att.attendee_phone}`}</p>
                                    </div>
                                    <span className="text-xs px-2 py-0.5 rounded-full border border-border capitalize bg-muted font-medium">
                                        {att.attendance_status}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </SectionCard>
        </>
    );
}

ActivitiesShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
