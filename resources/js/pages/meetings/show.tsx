import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { AvatarStack } from '../../components/common/detail-header';
import { Button } from '../../components/shadcn/button';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import { actionItemStatusTone, meetingStatusTone } from '../../lib/meetings';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import AuditHistory from '@/components/audit/audit-history';

type PageProps = {
    meeting: {
        id: number;
        meeting_number: string;
        title: string;
        description: string | null;
        starts_at: string | null;
        ends_at: string | null;
        location: string | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        organizer: string | null;
        organizer_user_id: number;
        agenda: string | null;
        notes: string | null;
        decisions: string | null;
        status: string;
        status_label: string;
    };
    participants: { id: number; user_id: number; name: string | null; role: string }[];
    action_items: {
        id: number;
        title: string;
        notes: string | null;
        owner: string | null;
        owner_user_id: number | null;
        due_date: string | null;
        status: string;
        task: { id: number; label: string } | null;
        terminal: boolean;
    }[];
    attachments: { id: number; title: string; original_name: string; size: number; uploaded_by: string | null }[];
    history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
    next_statuses: { key: string; label: string }[];
    reason_required: string[];
    attachment_rules: { max_kb: number; mimes: string[] };
    users: { id: number; label: string }[];
    can: {
        update: boolean;
        manageParticipants: boolean;
        manageNotes: boolean;
        viewNotes: boolean;
        createNote: boolean;
        manageActionItems: boolean;
        changeStatus: boolean;
        manageAttachments: boolean;
        createTask: boolean;
    };
};

const noteColumns: YajraColumn[] = [
    { data: 'note', title: 'Note', orderable: false },
    { data: 'author', title: 'Author', orderable: false, searchable: false },
    { data: 'written', title: 'Written', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900 whitespace-pre-wrap">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

export default function MeetingShow() {
    const { meeting, participants, action_items, attachments, history, next_statuses, reason_required, attachment_rules, users, can } = usePage<PageProps>().props;
    const base = `/meetings/${meeting.id}`;
    const [tab, setTab] = useTab(['overview', 'notes', 'actions', 'files', 'activity']);

    const notesForm = useForm({
        agenda: meeting.agenda ?? '',
        decisions: meeting.decisions ?? '',
    });
    const noteForm = useForm({ title: '', body: '' });
    const [editingNote, setEditingNote] = useState<number | null>(null);
    const [noteReload, setNoteReload] = useState(0);
    const statusForm = useForm({ status: '', reason: '' });
    const actionForm = useForm({
        title: '',
        notes: '',
        owner_user_id: '',
        due_date: '',
        status: 'open',
    });
    const [attachmentTitle, setAttachmentTitle] = useState('');

    const reasonNeeded = reason_required.includes(statusForm.data.status);

    function saveNotes(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        notesForm.post(`${base}/notes`, { preserveScroll: true });
    }

    function saveNote(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                noteForm.reset();
                setEditingNote(null);
                setNoteReload((value) => value + 1);
            },
        };

        if (editingNote === null) {
            noteForm.post(`${base}/meeting-notes`, options);
        } else {
            noteForm.put(`${base}/meeting-notes/${editingNote}`, options);
        }
    }

    function onNoteAction(action: string, data: DOMStringMap) {
        if (action === 'edit-note') {
            setEditingNote(Number(data.id));
            noteForm.setData({ title: data.title ?? '', body: data.body ?? '' });
        }

        if (action === 'delete-note' && window.confirm('Delete this note?')) {
            router.delete(`${base}/meeting-notes/${data.id}`, { preserveScroll: true, onSuccess: () => setNoteReload((value) => value + 1) });
        }
    }

    function changeStatus(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        statusForm.post(`${base}/status`, { preserveScroll: true, onSuccess: () => statusForm.reset() });
    }

    function addAction(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        actionForm.post(`${base}/action-items`, {
            preserveScroll: true,
            onSuccess: () => actionForm.reset('title', 'notes', 'owner_user_id', 'due_date'),
        });
    }

    return (
        <AccessShell title={meeting.title} hideHeader>
            <DetailHeader
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Meetings', href: '/meetings' },
                    ...(meeting.project ? [{ label: meeting.project.label, href: `/projects/${meeting.project.id}` }] : []),
                    { label: meeting.meeting_number },
                ]}
                avatar={meeting.title}
                title={meeting.title}
                badges={<Badge tone={meetingStatusTone(meeting.status)}>{meeting.status_label}</Badge>}
                meta={
                    <>
                        <span className="font-mono text-xs">{meeting.meeting_number}</span>
                        {meeting.starts_at && <> · {meeting.starts_at}</>}
                        {meeting.location && <> · {meeting.location}</>}
                        {meeting.organizer && <> · Organised by {meeting.organizer}</>}
                    </>
                }
                actions={
                    <>
                        <AvatarStack names={participants.map((participant) => participant.name)} />
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={`${base}/edit`}>
                                    <Pencil /> Edit
                                </Link>
                            </Button>
                        )}
                    </>
                }
                tabs={[
                    { key: 'overview', label: 'Overview' },
                    { key: 'notes', label: 'Agenda & notes' },
                    { key: 'actions', label: 'Action items', count: action_items.length },
                    { key: 'files', label: 'Files', count: attachments.length },
                    { key: 'activity', label: 'Activity' },
                ]}
                activeTab={tab}
                onTabChange={setTab}
            />

            {tab === 'overview' && (
                <>
            <Card title="Details">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Starts">{meeting.starts_at}</Detail>
                    <Detail label="Ends">{meeting.ends_at}</Detail>
                    <Detail label="Location">{meeting.location}</Detail>
                    <Detail label="Scope">{meeting.project?.label ?? meeting.unit}</Detail>
                    <Detail label="Organizer">{meeting.organizer}</Detail>
                    <div className="sm:col-span-3">
                        <Detail label="Description">{meeting.description}</Detail>
                    </div>
                </dl>
            </Card>
            <Card title="Participants">
                <ul className="space-y-2 text-sm">
                    {participants.length === 0 && <li className="text-slate-500">No participants listed.</li>}
                    {participants.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center gap-2">
                            <span className="font-medium text-slate-900">{p.name}</span>
                            <Badge tone="slate">{humanize(p.role)}</Badge>
                            {p.user_id === meeting.organizer_user_id && <Badge tone="indigo">organizer</Badge>}
                        </li>
                    ))}
                </ul>
            </Card>
            {can.changeStatus && next_statuses.length > 0 && (
                <Card title="Change status">
                    <form onSubmit={changeStatus} className="grid gap-4 sm:grid-cols-3" noValidate>
                        <Field label="New status" htmlFor="status" error={statusForm.errors.status}>
                            <select id="status" className={inputClass} value={statusForm.data.status} onChange={(e) => statusForm.setData('status', e.target.value)}>
                                <option value="">Choose</option>
                                {next_statuses.map((s) => (
                                    <option key={s.key} value={s.key}>{s.label}</option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label={reasonNeeded ? 'Reason (required)' : 'Reason (optional)'} htmlFor="reason" error={statusForm.errors.reason}>
                                <input id="reason" className={inputClass} value={statusForm.data.reason} onChange={(e) => statusForm.setData('reason', e.target.value)} />
                            </Field>
                        </div>
                        <div>
                            <button type="submit" className={primaryButton} disabled={statusForm.processing || statusForm.data.status === ''}>
                                Change status
                            </button>
                        </div>
                    </form>
                </Card>
            )}
                </>
            )}

            {tab === 'notes' && (
                <>
            {(can.manageNotes || meeting.agenda || meeting.decisions) && (
                <Card title="Agenda & decisions">
                    {can.manageNotes ? (
                        <form onSubmit={saveNotes} className="space-y-4" noValidate>
                            <Field label="Agenda" htmlFor="agenda" error={notesForm.errors.agenda}>
                                <textarea id="agenda" rows={4} className={inputClass} value={notesForm.data.agenda} onChange={(e) => notesForm.setData('agenda', e.target.value)} />
                            </Field>
                            <Field label="Decisions" htmlFor="decisions" error={notesForm.errors.decisions}>
                                <textarea id="decisions" rows={4} className={inputClass} value={notesForm.data.decisions} onChange={(e) => notesForm.setData('decisions', e.target.value)} />
                            </Field>
                            <button type="submit" className={primaryButton} disabled={notesForm.processing}>
                                Save agenda & decisions
                            </button>
                        </form>
                    ) : (
                        <dl className="grid gap-4">
                            <Detail label="Agenda">{meeting.agenda}</Detail>
                            <Detail label="Decisions">{meeting.decisions}</Detail>
                        </dl>
                    )}
                </Card>
            )}

            {(can.viewNotes || can.createNote) && (
                <Card title="Meeting notes" description="Each note keeps its author. What you see depends on your permission: only your own notes, your unit's notes, or all notes.">
                    {can.createNote && (
                        <form onSubmit={saveNote} className="mb-6 space-y-4" noValidate>
                            <Field label="Title (optional)" htmlFor="note_title" error={noteForm.errors.title}>
                                <input id="note_title" className={inputClass} value={noteForm.data.title} onChange={(e) => noteForm.setData('title', e.target.value)} />
                            </Field>
                            <Field label="Note" htmlFor="note_body" error={noteForm.errors.body}>
                                <textarea id="note_body" rows={4} className={inputClass} value={noteForm.data.body} onChange={(e) => noteForm.setData('body', e.target.value)} />
                            </Field>
                            <div className="flex items-center gap-3">
                                <button type="submit" className={primaryButton} disabled={noteForm.processing || noteForm.data.body.trim() === ''}>
                                    {editingNote === null ? 'Add note' : 'Save note'}
                                </button>
                                {editingNote !== null && (
                                    <button type="button" className={linkButton} onClick={() => { setEditingNote(null); noteForm.reset(); }}>
                                        Cancel
                                    </button>
                                )}
                            </div>
                        </form>
                    )}
                    <YajraTable
                        ajaxUrl={`${base}/meeting-notes/data`}
                        columns={noteColumns}
                        order={null}
                        variant="cards"
                        reloadKey={noteReload}
                        onAction={onNoteAction}
                        emptyMessage="No notes to show."
                        searchPlaceholder="Search notes"
                    />
                </Card>
            )}
                </>
            )}

            {tab === 'actions' && (
                <>
            <Card title="Action items" description="Follow-ups from the meeting. Optionally promote an item into a tracked task.">
                <ul className="space-y-3">
                    {action_items.length === 0 && <li className="text-sm text-slate-500">No action items yet.</li>}
                    {action_items.map((item) => (
                        <li key={item.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium text-slate-900">{item.title}</span>
                                <Badge tone={actionItemStatusTone(item.status)}>{humanize(item.status)}</Badge>
                                {item.owner && <span className="text-slate-600">· {item.owner}</span>}
                                {item.due_date && <span className="text-slate-500">· due {item.due_date}</span>}
                            </div>
                            {item.notes && <p className="mt-1 text-slate-700">{item.notes}</p>}
                            {item.task && (
                                <Link href={`/tasks/${item.task.id}`} className={`${linkButton} mt-1 inline-block`}>
                                    {item.task.label}
                                </Link>
                            )}
                            {can.manageActionItems && (
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {!item.terminal && (
                                        <button
                                            type="button"
                                            className={linkButton}
                                            onClick={() => router.put(`${base}/action-items/${item.id}`, { title: item.title, notes: item.notes ?? '', owner_user_id: item.owner_user_id ?? '', due_date: item.due_date ?? '', status: 'done' }, { preserveScroll: true })}
                                        >
                                            Mark done
                                        </button>
                                    )}
                                    {!item.task && can.createTask && (
                                        <button type="button" className={primaryButton} onClick={() => router.post(`${base}/action-items/${item.id}/promote`, {}, { preserveScroll: true })}>
                                            Create task
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className={dangerButton}
                                        onClick={() => {
                                            if (window.confirm('Remove this action item?')) {
                                                router.delete(`${base}/action-items/${item.id}`, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Remove
                                    </button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>

                {can.manageActionItems && (
                    <form onSubmit={addAction} className="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2" noValidate>
                        <div className="sm:col-span-2">
                            <Field label="New action item" htmlFor="action_title" error={actionForm.errors.title}>
                                <input id="action_title" className={inputClass} value={actionForm.data.title} onChange={(e) => actionForm.setData('title', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Owner" htmlFor="action_owner">
                            <select id="action_owner" className={inputClass} value={actionForm.data.owner_user_id} onChange={(e) => actionForm.setData('owner_user_id', e.target.value)}>
                                <option value="">Unassigned</option>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>{u.label}</option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Due date" htmlFor="action_due">
                            <input id="action_due" type="date" className={inputClass} value={actionForm.data.due_date} onChange={(e) => actionForm.setData('due_date', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Notes" htmlFor="action_notes">
                                <input id="action_notes" className={inputClass} value={actionForm.data.notes} onChange={(e) => actionForm.setData('notes', e.target.value)} />
                            </Field>
                        </div>
                        <div>
                            <button type="submit" className={primaryButton} disabled={actionForm.processing || actionForm.data.title.trim() === ''}>
                                Add action item
                            </button>
                        </div>
                    </form>
                )}
            </Card>
                </>
            )}

            {tab === 'files' && (
                <>
            <Card title="Attachments">
                <ul className="space-y-2 text-sm">
                    {attachments.length === 0 && <li className="text-slate-500">No attachments.</li>}
                    {attachments.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center gap-2">
                            <a className="font-medium text-indigo-600 hover:text-indigo-800" href={`${base}/attachments/${a.id}/download`}>
                                {a.title} ({a.original_name})
                            </a>
                            {can.manageAttachments && (
                                <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/attachments/${a.id}`, { preserveScroll: true })}>
                                    Remove
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
                {can.manageAttachments && (
                    <form
                        className="mt-4 flex flex-wrap items-end gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const formEl = event.currentTarget;
                            const fileInput = formEl.querySelector<HTMLInputElement>('input[type=file]');
                            const file = fileInput?.files?.[0];
                            if (!file) {
                                return;
                            }
                            router.post(
                                `${base}/attachments`,
                                { title: attachmentTitle || file.name, file },
                                { forceFormData: true, preserveScroll: true, onSuccess: () => setAttachmentTitle('') },
                            );
                        }}
                    >
                        <input className={inputClass} placeholder="Title" value={attachmentTitle} onChange={(e) => setAttachmentTitle(e.target.value)} />
                        <input type="file" accept={attachment_rules.mimes.map((m) => `.${m}`).join(',')} />
                        <button type="submit" className={linkButton}>
                            Upload
                        </button>
                    </form>
                )}
            </Card>
                </>
            )}

            {tab === 'activity' && (
                <>
            <Card title="Status history">
                <ul className="space-y-2 text-sm">
                    {history.length === 0 && <li className="text-slate-500">No history.</li>}
                    {history.map((entry) => (
                        <li key={entry.id}>
                            <span className="font-medium text-slate-900">{entry.from === null ? `Created as ${entry.to}` : `${entry.from} → ${entry.to}`}</span>
                            <span className="text-slate-500">
                                {' '}
                                · {entry.at ?? ''}
                                {entry.by ? ` · ${entry.by}` : ''}
                            </span>
                            {entry.reason && <span className="block text-slate-600">{entry.reason}</span>}
                        </li>
                    ))}
                </ul>
            </Card>
                </>
            )}
        <AuditHistory type="meeting" id={meeting.id} />
        </AccessShell>
    );
}
