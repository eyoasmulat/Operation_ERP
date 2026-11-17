import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Ban, CheckCircle2, Download, FileText, Paperclip, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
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

type Attachment = {
    id: number;
    title: string;
    original_name: string;
    size: number;
    uploaded_by?: string | null;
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
    cancellation_reason?: string | null;
    cancelled_at?: string | null;
    related_type: string;
    related_id: number;
    owner?: Person;
    assigned_to?: Person;
    performed_by?: Person;
    participants?: Person[];
    external_attendees?: ExternalAttendee[];
    host_meeting?: {
        id: number;
        meeting_number: string;
        title: string;
        attachments?: Attachment[];
    } | null;
};

type Props = {
    activity: Activity;
    relatedOptions: Record<string, RelatedOption[]>;
    times: { due: string | null; completed: string | null; cancelled?: string | null };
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
    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [cancellationReason, setCancellationReason] = useState('');
    const [cancelError, setCancelError] = useState<string | null>(null);
    const [cancelling, setCancelling] = useState(false);

    const relatedLabel =
        (relatedOptions[activity.related_type] ?? []).find((item) => item.id === activity.related_id)?.label ??
        `${activity.related_type} #${activity.related_id}`;
    const isOpen = activity.status === 'open';
    const isCancelled = activity.status === 'cancelled';
    const attachments = activity.host_meeting?.attachments ?? [];

    function handleCancelSubmit(e: FormEvent) {
        e.preventDefault();
        if (cancellationReason.trim().length < 3) {
            setCancelError('Please enter a cancellation reason (minimum 3 characters).');
            return;
        }

        setCancelError(null);
        setCancelling(true);
        router.post(
            `/crm/activities/${activity.id}/cancel`,
            { cancellation_reason: cancellationReason },
            {
                onFinish: () => {
                    setCancelling(false);
                    setCancelModalOpen(false);
                },
                onError: (errs) => {
                    setCancelError(errs.cancellation_reason ?? 'Failed to cancel activity.');
                    setCancelling(false);
                },
            },
        );
    }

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
                            <>
                                <Button type="button" onClick={() => router.post(`/crm/activities/${activity.id}/complete`)}>
                                    <CheckCircle2 className="size-4 mr-1 text-emerald-500" /> Mark completed
                                </Button>
                                <Button type="button" variant="secondary" onClick={() => setCancelModalOpen(true)}>
                                    <Ban className="size-4 mr-1 text-rose-500" /> Cancel activity
                                </Button>
                            </>
                        )}
                        <ArchiveButton href={`/crm/activities/${activity.id}`} />
                    </div>
                }
            />
            <FlashMessage />

            {/* Cancellation Notice Banner */}
            {isCancelled && (
                <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50/70 p-4 text-rose-950 shadow-xs">
                    <div className="flex items-start gap-3">
                        <AlertCircle className="size-5 text-rose-600 shrink-0 mt-0.5" />
                        <div>
                            <h4 className="text-sm font-bold text-rose-900">Activity Cancelled</h4>
                            <p className="mt-1 text-xs text-rose-800">
                                <strong>Reason:</strong> {activity.cancellation_reason || 'No specific reason provided.'}
                            </p>
                            {times.cancelled && (
                                <p className="mt-0.5 text-[11px] text-rose-700">Cancelled on {times.cancelled}</p>
                            )}
                        </div>
                    </div>
                </div>
            )}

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

            {/* Attached Documents & Media */}
            {activity.host_meeting && attachments.length > 0 && (
                <SectionCard
                    title={`Attached Documents & Files (${attachments.length})`}
                    className="mt-6"
                >
                    <ul className="divide-y divide-border/70 rounded-xl border border-border bg-card overflow-hidden">
                        {attachments.map((att) => (
                            <li key={att.id} className="flex items-center justify-between p-3.5 hover:bg-muted/20 transition-colors">
                                <div className="flex items-center gap-3 min-w-0 pr-3">
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 border border-blue-200">
                                        <FileText className="size-4" />
                                    </div>
                                    <div className="truncate">
                                        <a
                                            href={`/meetings/${activity.host_meeting?.id}/attachments/${att.id}/download`}
                                            className="font-semibold text-sm text-foreground hover:text-primary hover:underline truncate block"
                                            title={att.original_name}
                                        >
                                            {att.original_name}
                                        </a>
                                        <p className="text-xs text-muted-foreground">
                                            {(att.size / 1024).toFixed(0)} KB {att.uploaded_by && `• Uploaded by ${att.uploaded_by}`}
                                        </p>
                                    </div>
                                </div>
                                <a
                                    href={`/meetings/${activity.host_meeting?.id}/attachments/${att.id}/download`}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted transition-colors shrink-0 shadow-xs"
                                >
                                    <Download className="size-3.5" />
                                    <span>Download</span>
                                </a>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}

            {/* Cancel Activity Modal */}
            {cancelModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold text-foreground flex items-center gap-2">
                                <Ban className="size-5 text-rose-500" /> Cancel Activity
                            </h3>
                            <button
                                type="button"
                                onClick={() => setCancelModalOpen(false)}
                                className="rounded-lg p-1 text-muted-foreground hover:text-foreground"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Please provide a reason for cancelling this activity. This cancellation reason will be permanently recorded in the activity log.
                        </p>
                        <form onSubmit={handleCancelSubmit} className="space-y-4">
                            <div>
                                <label htmlFor="cancellation_reason" className="block text-xs font-semibold text-foreground mb-1.5">
                                    Cancellation Reason <span className="text-destructive">*</span>
                                </label>
                                <textarea
                                    id="cancellation_reason"
                                    rows={3}
                                    required
                                    value={cancellationReason}
                                    onChange={(e) => setCancellationReason(e.target.value)}
                                    placeholder="Explain why this activity or meeting is being cancelled…"
                                    className="w-full rounded-lg border border-input bg-background p-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                                />
                                {cancelError && <p className="mt-1 text-xs text-destructive">{cancelError}</p>}
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="secondary" onClick={() => setCancelModalOpen(false)}>
                                    Keep activity
                                </Button>
                                <Button type="submit" loading={cancelling} className="bg-rose-600 hover:bg-rose-700 text-white">
                                    Confirm Cancellation
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </>
    );
}

ActivitiesShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
