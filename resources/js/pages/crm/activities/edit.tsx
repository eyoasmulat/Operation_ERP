import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertCircle, FileText, Paperclip, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import { SearchableMultiSelect } from '../../../components/common/searchable-select';
import FormCard from '../../../components/crm/form-card';
import LookupSelect from '../../../components/crm/lookup-select';
import SchedulePicker from '../../../components/meetings/schedule-picker';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import type { Option } from '../../../types/crm';

type RelatedOption = { id: number; label: string };
type Choice = { value: string; label: string };

type Activity = {
    id: number;
    number: string;
    type: string;
    subject: string;
    body?: string | null;
    status: string;
    cancellation_reason?: string | null;
    cancelled_at?: string | null;
    starts_at?: string | null;
    ends_at?: string | null;
    meeting_mode?: string | null;
    meeting_url?: string | null;
    location?: string | null;
    agenda?: string | null;
    related_type: string;
    related_id: number;
    owner_id?: number | null;
    assigned_to_id?: number | null;
    participants?: { id: number; name?: string }[];
    host_meeting?: {
        id: number;
        attachments?: { id: number; original_name: string; size: number }[];
    } | null;
};

type Props = {
    activity: Activity;
    users: Option[];
    relatedOptions: Record<string, RelatedOption[]>;
    types: Choice[];
    statuses: Choice[];
    relatedTypes: Choice[];
    dueAtInput: string | null;
    minAdvanceHours?: number;
};

export default function ActivitiesEdit({
    activity,
    users,
    relatedOptions,
    types,
    statuses,
    relatedTypes,
    dueAtInput,
    minAdvanceHours = 2,
}: Props) {
    const [fileError, setFileError] = useState<string | null>(null);

    const { data, setData, put, processing, errors } = useForm({
        type: activity.type,
        subject: activity.subject ?? '',
        body: activity.body ?? '',
        status: activity.status,
        cancellation_reason: activity.cancellation_reason ?? '',
        due_at: dueAtInput ?? '',
        starts_at: activity.starts_at ? activity.starts_at.slice(0, 16) : '',
        ends_at: activity.ends_at ? activity.ends_at.slice(0, 16) : '',
        meeting_mode: activity.meeting_mode ?? 'video',
        meeting_url: activity.meeting_url ?? '',
        location: activity.location ?? '',
        agenda: activity.agenda ?? '',
        related_type: activity.related_type,
        related_id: String(activity.related_id),
        owner_id: activity.owner_id ? String(activity.owner_id) : '',
        assigned_to_id: activity.assigned_to_id ? String(activity.assigned_to_id) : '',
        participant_ids: (activity.participants ?? []).map((person) => String(person.id)),
        attachments: [] as File[],
    });

    const relatedItems = relatedOptions[data.related_type] ?? [];

    function handleFiles(files: FileList | null) {
        if (!files) return;
        setFileError(null);
        const next = [...data.attachments];
        const maxBytes = 10 * 1024 * 1024; // 10MB

        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            if (next.length >= 10) {
                setFileError('You can attach at most 10 files.');
                break;
            }
            if (file.size > maxBytes) {
                setFileError(`${file.name} is larger than the 10MB limit.`);
                continue;
            }
            next.push(file);
        }

        setData('attachments', next);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (data.attachments && data.attachments.length > 0) {
            router.post(
                `/crm/activities/${activity.id}`,
                {
                    ...data,
                    _method: 'put',
                },
                {
                    forceFormData: true,
                },
            );
        } else {
            put(`/crm/activities/${activity.id}`);
        }
    }

    return (
        <>
            <Head title={`Edit ${activity.number}`} />
            <PageHeader
                breadcrumbs={[{ label: 'CRM' }, { label: 'Activities', href: '/crm/activities' }, { label: 'Edit' }]}
                title={`Edit ${activity.number}`}
                description="Changes are saved to the audit log."
                actions={<Link href={`/crm/activities/${activity.id}`}>Back</Link>}
            />
            <FormCard onSubmit={submit} errors={errors}>
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="Type" htmlFor="type" required error={errors.type}>
                        <Select
                            id="type"
                            value={data.type}
                            hasError={Boolean(errors.type)}
                            onChange={(e) => {
                                const newType = e.target.value;
                                setData('type', newType);
                                if (newType === 'meeting' && !data.starts_at) {
                                    const d = new Date();
                                    d.setHours(d.getHours() + Math.max(1, minAdvanceHours) + 1);
                                    d.setMinutes(d.getMinutes() > 30 ? 60 : 30);
                                    const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}T${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
                                    const dEnd = new Date(d.getTime() + 60 * 60 * 1000);
                                    const isoEnd = `${dEnd.getFullYear()}-${String(dEnd.getMonth() + 1).padStart(2, '0')}-${String(dEnd.getDate()).padStart(2, '0')}T${String(dEnd.getHours()).padStart(2, '0')}:${String(dEnd.getMinutes()).padStart(2, '0')}`;
                                    setData((prev) => ({ ...prev, type: newType, starts_at: iso, ends_at: isoEnd, due_at: iso }));
                                }
                            }}
                        >
                            {types.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Status" htmlFor="status" error={errors.status}>
                        <Select id="status" value={data.status} hasError={Boolean(errors.status)} onChange={(e) => setData('status', e.target.value)}>
                            {statuses.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    {data.status === 'cancelled' && (
                        <div className="md:col-span-2 rounded-xl border border-rose-200 bg-rose-50/50 p-4">
                            <FormField label="Cancellation Reason" htmlFor="cancellation_reason" required error={errors.cancellation_reason}>
                                <Textarea
                                    id="cancellation_reason"
                                    rows={2}
                                    value={data.cancellation_reason}
                                    onChange={(e) => setData('cancellation_reason', e.target.value)}
                                    placeholder="Explain why this activity is being cancelled…"
                                    hasError={Boolean(errors.cancellation_reason)}
                                />
                            </FormField>
                        </div>
                    )}
                    <FormField label="Subject" htmlFor="subject" required error={errors.subject}>
                        <Input id="subject" value={data.subject} hasError={Boolean(errors.subject)} onChange={(e) => setData('subject', e.target.value)} />
                    </FormField>
                    {data.type !== 'meeting' && (
                        <FormField label="Due at" htmlFor="due_at" error={errors.due_at}>
                            <Input id="due_at" type="datetime-local" value={data.due_at} hasError={Boolean(errors.due_at)} onChange={(e) => setData('due_at', e.target.value)} />
                        </FormField>
                    )}
                    <FormField label="Related to" htmlFor="related_type" required error={errors.related_type}>
                        <Select
                            id="related_type"
                            value={data.related_type}
                            hasError={Boolean(errors.related_type)}
                            onChange={(e) => {
                                setData('related_type', e.target.value);
                                setData('related_id', '');
                            }}
                        >
                            {relatedTypes.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Record" htmlFor="related_id" required error={errors.related_id}>
                        <LookupSelect
                            id="related_id"
                            value={data.related_id}
                            items={relatedItems}
                            hasError={Boolean(errors.related_id)}
                            onChange={(value) => setData('related_id', value)}
                        />
                    </FormField>
                    <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                        <LookupSelect id="owner_id" value={data.owner_id} items={users} onChange={(value) => setData('owner_id', value)} />
                    </FormField>
                    <FormField label="Assignee" htmlFor="assigned_to_id" error={errors.assigned_to_id}>
                        <LookupSelect id="assigned_to_id" value={data.assigned_to_id} items={users} onChange={(value) => setData('assigned_to_id', value)} emptyLabel="Unassigned" />
                    </FormField>
                </div>

                {data.type === 'meeting' && (
                    <div className="space-y-6 pt-2">
                        {minAdvanceHours > 0 && (
                            <div className="flex items-center gap-2 rounded-xl border border-amber-200/80 bg-amber-50/70 p-3 text-xs text-amber-900 shadow-xs">
                                <AlertCircle className="size-4 shrink-0 text-amber-600" />
                                <span>
                                    <strong>CRM Advance Notice Rule:</strong> Meetings must be scheduled at least <strong>{minAdvanceHours} hour{minAdvanceHours === 1 ? '' : 's'}</strong> in advance.
                                </span>
                            </div>
                        )}

                        {/* Chapter 02: Date, Time & Schedule */}
                        <div>
                            <div className="mb-3">
                                <h3 className="text-sm font-bold text-foreground">02 · Date, Time & Schedule</h3>
                                <p className="text-xs text-muted-foreground">Pick the meeting date, start time, and planned session duration.</p>
                            </div>
                            <SchedulePicker
                                startsAt={data.starts_at}
                                endsAt={data.ends_at}
                                onChange={(startsAt, endsAt) => {
                                    setData((prev) => ({
                                        ...prev,
                                        starts_at: startsAt,
                                        ends_at: endsAt,
                                        due_at: startsAt,
                                    }));
                                }}
                                errors={{
                                    starts_at: errors.starts_at,
                                    ends_at: errors.ends_at,
                                }}
                            />
                        </div>

                        {/* Attendees Roster */}
                        <div className="rounded-xl border border-border bg-card p-4 space-y-3 shadow-xs">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Meeting Attendees</h4>
                            <FormField label="Invited Team Members" htmlFor="participant_ids" error={errors.participant_ids}>
                                <SearchableMultiSelect
                                    id="participant_ids"
                                    options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                    value={data.participant_ids}
                                    onChange={(vals) => setData('participant_ids', vals)}
                                    placeholder="Select participants to invite…"
                                    searchPlaceholder="Search people by name…"
                                    hasError={Boolean(errors.participant_ids)}
                                />
                            </FormField>
                        </div>

                        {/* Mode & Location Details */}
                        <div className="rounded-xl border border-border bg-muted/20 p-4 space-y-4 shadow-xs">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Meeting Mode & Links</h4>
                            <div className="grid gap-4 md:grid-cols-3">
                                <FormField label="Meeting Mode" htmlFor="meeting_mode" error={errors.meeting_mode}>
                                    <Select id="meeting_mode" value={data.meeting_mode} onChange={(e) => setData('meeting_mode', e.target.value)}>
                                        <option value="video">Video Call</option>
                                        <option value="in_person">In Person</option>
                                        <option value="phone">Phone Call</option>
                                    </Select>
                                </FormField>
                                <FormField label="Meeting Link / URL" htmlFor="meeting_url" error={errors.meeting_url} className="md:col-span-2">
                                    <Input id="meeting_url" placeholder="https://meet.google.com/..." value={data.meeting_url} onChange={(e) => setData('meeting_url', e.target.value)} />
                                </FormField>
                            </div>
                            <FormField label="Location" htmlFor="location" error={errors.location}>
                                <Input id="location" placeholder="Office, Room, Address" value={data.location} onChange={(e) => setData('location', e.target.value)} />
                            </FormField>
                            <FormField label="Agenda" htmlFor="agenda" error={errors.agenda}>
                                <Textarea id="agenda" rows={2} placeholder="Key discussion topics, goals..." value={data.agenda} onChange={(e) => setData('agenda', e.target.value)} />
                            </FormField>
                        </div>

                        {/* Existing Attachments on Host Meeting */}
                        {activity.host_meeting?.attachments && activity.host_meeting.attachments.length > 0 && (
                            <div className="rounded-xl border border-border bg-card p-4 space-y-2 shadow-xs">
                                <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Attached Files</h4>
                                <ul className="space-y-1.5">
                                    {activity.host_meeting.attachments.map((file) => (
                                        <li key={file.id} className="flex items-center justify-between rounded-lg border border-border bg-background px-3 py-1.5 text-xs">
                                            <div className="flex items-center gap-2 truncate">
                                                <FileText className="size-3.5 text-muted-foreground shrink-0" />
                                                <span className="truncate font-medium">{file.original_name}</span>
                                                <span className="text-[10px] text-muted-foreground shrink-0">({(file.size / 1024).toFixed(0)} KB)</span>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {/* Add Attachments */}
                        <div className="rounded-xl border border-border bg-card p-4 space-y-3 shadow-xs">
                            <div className="flex items-center justify-between">
                                <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Add Attachments (Images & Documents)</h4>
                                <span className="text-[11px] text-muted-foreground">PDF, Office, Images up to 10MB</span>
                            </div>
                            <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-border bg-muted/30 px-4 py-2.5 text-xs font-semibold text-foreground hover:bg-muted/60 transition-colors">
                                <Paperclip className="size-4 text-primary" />
                                <span>Choose files to attach</span>
                                <input
                                    type="file"
                                    multiple
                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.webp"
                                    className="hidden"
                                    onChange={(e) => handleFiles(e.target.files)}
                                />
                            </label>
                            {fileError && <p className="text-xs font-medium text-destructive">{fileError}</p>}
                            {errors.attachments && <p className="text-xs font-medium text-destructive">{errors.attachments}</p>}
                            {data.attachments.length > 0 && (
                                <ul className="space-y-1.5 pt-1">
                                    {data.attachments.map((file, idx) => (
                                        <li key={`${file.name}-${idx}`} className="flex items-center justify-between rounded-lg border border-border bg-background px-3 py-1.5 text-xs shadow-xs">
                                            <div className="flex items-center gap-2 truncate pr-2">
                                                <FileText className="size-3.5 text-muted-foreground shrink-0" />
                                                <span className="truncate font-medium">{file.name}</span>
                                                <span className="text-[10px] text-muted-foreground shrink-0">({(file.size / 1024).toFixed(0)} KB)</span>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setData('attachments', data.attachments.filter((_, i) => i !== idx))}
                                                className="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-colors"
                                                title="Remove file"
                                            >
                                                <X className="size-3.5" />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                )}

                <FormField label="Notes / Description" htmlFor="body" error={errors.body}>
                    <Textarea id="body" value={data.body} rows={3} onChange={(e) => setData('body', e.target.value)} />
                </FormField>

                <div className="flex justify-end gap-2">
                    <Link href={`/crm/activities/${activity.id}`}>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </Link>
                    <Button type="submit" loading={processing}>
                        Save changes
                    </Button>
                </div>
            </FormCard>
        </>
    );
}

ActivitiesEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
