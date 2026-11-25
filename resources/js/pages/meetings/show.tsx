import { FormEvent, ReactNode, useEffect, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, Check, CheckCircle2, Download, Info, Pencil, Plus, Trash2, X } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { AvatarStack } from '../../components/common/detail-header';
import { SearchableSelect } from '../../components/common/searchable-select';
import { Button } from '../../components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '../../components/shadcn/dialog';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { fileSize, humanize } from '../../lib/projects';
import { actionItemStatusTone, meetingStatusTone } from '../../lib/meetings';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import AuditHistory from '../../components/audit/audit-history';
import { cn } from '../../lib/utils';

type StickyNoteState = {
    id: number | null;
    title: string;
    body: string;
    author: string;
    written: string;
    canEdit: boolean;
    mode: 'view' | 'edit' | 'create';
};

type AgendaRow = {
    key: string;
    topic: string;
    decision: string;
};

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
        crm?: { type: string; id: number; label: string; url: string } | null;
        organizer: string | null;
        organizer_user_id: number;
        agenda: string | null;
        notes: string | null;
        decisions: string | null;
        status: string;
        status_label: string;
    };
    agenda_items: { id: number; topic: string; decision: string | null; sort_order: number }[];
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
    { data: 'note', title: 'Sticky note', orderable: false },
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

function StickyNoteDialog({
    open,
    note,
    processing,
    errors,
    onOpenChange,
    onChange,
    onSave,
    onEdit,
}: {
    open: boolean;
    note: StickyNoteState | null;
    processing: boolean;
    errors: { title?: string; body?: string };
    onOpenChange: (open: boolean) => void;
    onChange: (patch: Partial<StickyNoteState>) => void;
    onSave: () => void;
    onEdit: () => void;
}) {
    if (note === null) {
        return null;
    }

    const editing = note.mode === 'edit' || note.mode === 'create';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(
                    'max-w-md border-amber-300/80 bg-[#fff7d6] p-0 shadow-[0_18px_50px_rgba(120,90,20,0.28)] sm:max-w-md',
                    'rotate-[-1.25deg]',
                )}
            >
                <div className="relative overflow-hidden rounded-2xl">
                    <div className="pointer-events-none absolute inset-x-10 top-0 h-4 -translate-y-1 rounded-b-md bg-amber-200/80 shadow-sm" />
                    <div className="space-y-4 p-6 pt-8">
                        <DialogHeader>
                            <DialogTitle className="font-semibold text-amber-950">
                                {note.mode === 'create' ? 'New sticky note' : note.title || 'Meeting note'}
                            </DialogTitle>
                            <DialogDescription className="text-amber-900/70">
                                {note.mode === 'create'
                                    ? 'Personal or team notes from the discussion. Separate from the shared agenda.'
                                    : [note.author, note.written].filter(Boolean).join(' · ') || 'Meeting note'}
                            </DialogDescription>
                        </DialogHeader>

                        {editing ? (
                            <div className="space-y-3">
                                <Field label="Title (optional)" htmlFor="sticky_title" error={errors.title}>
                                    <input
                                        id="sticky_title"
                                        className={cn(inputClass, 'border-amber-300/70 bg-[#fffced]')}
                                        value={note.title}
                                        onChange={(e) => onChange({ title: e.target.value })}
                                    />
                                </Field>
                                <Field label="Note" htmlFor="sticky_body" error={errors.body}>
                                    <textarea
                                        id="sticky_body"
                                        rows={8}
                                        className={cn(inputClass, 'border-amber-300/70 bg-[#fffced]')}
                                        value={note.body}
                                        onChange={(e) => onChange({ body: e.target.value })}
                                    />
                                </Field>
                            </div>
                        ) : (
                            <div className="min-h-40 whitespace-pre-wrap text-sm leading-relaxed text-amber-950">
                                {note.body || <span className="text-amber-800/60">Empty note</span>}
                            </div>
                        )}

                        <DialogFooter className="gap-2 sm:justify-between">
                            <Button type="button" variant="ghost" className="text-amber-900" onClick={() => onOpenChange(false)}>
                                Close
                            </Button>
                            <div className="flex gap-2">
                                {!editing && note.canEdit && (
                                    <Button type="button" variant="outline" className="border-amber-300 bg-[#fffced]" onClick={onEdit}>
                                        Edit
                                    </Button>
                                )}
                                {editing && (
                                    <Button
                                        type="button"
                                        className="bg-amber-700 text-white hover:bg-amber-800"
                                        disabled={processing || note.body.trim() === ''}
                                        onClick={onSave}
                                    >
                                        {note.mode === 'create' ? 'Add note' : 'Save note'}
                                    </Button>
                                )}
                            </div>
                        </DialogFooter>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function toAgendaRows(items: PageProps['agenda_items']): AgendaRow[] {
    return items.map((item) => ({
        key: `saved-${item.id}`,
        topic: item.topic,
        decision: item.decision ?? '',
    }));
}

export default function MeetingShow() {
    const page = usePage<PageProps>().props;
    const { meeting, participants, action_items, attachments, history, next_statuses, reason_required, attachment_rules, users, can } = page;
    const agenda_items = page.agenda_items ?? [];
    const base = `/meetings/${meeting.id}`;
    const [tab, setTab] = useTab(['overview', 'notes', 'actions', 'files', 'activity']);

    const agendaForm = useForm<{ items: { topic: string; decision: string | null }[] }>({ items: [] });
    const noteForm = useForm({ title: '', body: '' });
    const [agendaRows, setAgendaRows] = useState<AgendaRow[]>(() => toAgendaRows(agenda_items));
    const [stickyNote, setStickyNote] = useState<StickyNoteState | null>(null);
    const [noteReload, setNoteReload] = useState(0);
    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);
    const [promotingId, setPromotingId] = useState<number | null>(null);
    const [promoteError, setPromoteError] = useState<string | null>(null);
    const [promoteSuccess, setPromoteSuccess] = useState<string | null>(null);
    const canPromoteToTask = can.createTask && Boolean(meeting.project || meeting.unit);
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

    useEffect(() => {
        setAgendaRows(toAgendaRows(agenda_items));
    }, [agenda_items]);

    function promoteActionItem(itemId: number) {
        setPromotingId(itemId);
        setPromoteError(null);
        setPromoteSuccess(null);

        router.post(
            `${base}/action-items/${itemId}/promote`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPromoteError(null);
                    setPromoteSuccess('Task created and linked to this action item.');
                    setTimeout(() => setPromoteSuccess(null), 6000);
                },
                onError: (errors) => {
                    const firstMessage = Object.values(errors).find((value): value is string => typeof value === 'string' && value.trim() !== '');
                    setPromoteError(firstMessage ?? 'Unable to create a task from this action item.');
                },
                onFinish: () => setPromotingId(null),
            },
        );
    }

    function saveAgenda(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const items = agendaRows
            .map((row) => ({
                topic: row.topic.trim(),
                decision: row.decision.trim() === '' ? null : row.decision.trim(),
            }))
            .filter((row) => row.topic !== '');

        agendaForm.transform(() => ({ items }));
        agendaForm.post(`${base}/notes`, {
            preserveScroll: true,
            onFinish: () => agendaForm.transform((data) => data),
        });
    }

    function addAgendaRow() {
        setAgendaRows((rows) => [
            ...rows,
            { key: `new-${Date.now()}-${rows.length}`, topic: '', decision: '' },
        ]);
    }

    function openStickyFromDataset(data: DOMStringMap, mode: 'view' | 'edit') {
        setStickyNote({
            id: data.id ? Number(data.id) : null,
            title: data.title ?? '',
            body: data.body ?? '',
            author: data.author ?? '',
            written: data.written ?? '',
            canEdit: data.canEdit === '1',
            mode,
        });
        noteForm.setData({ title: data.title ?? '', body: data.body ?? '' });
    }

    function saveStickyNote() {
        if (stickyNote === null) {
            return;
        }

        noteForm.setData({ title: stickyNote.title, body: stickyNote.body });
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                noteForm.reset();
                setStickyNote(null);
                setNoteReload((value) => value + 1);
            },
        };

        if (stickyNote.mode === 'create' || stickyNote.id === null) {
            noteForm.transform(() => ({ title: stickyNote.title, body: stickyNote.body }));
            noteForm.post(`${base}/meeting-notes`, {
                ...options,
                onFinish: () => noteForm.transform((data) => data),
            });
        } else {
            noteForm.transform(() => ({ title: stickyNote.title, body: stickyNote.body }));
            noteForm.put(`${base}/meeting-notes/${stickyNote.id}`, {
                ...options,
                onFinish: () => noteForm.transform((data) => data),
            });
        }
    }

    function onNoteAction(action: string, data: DOMStringMap) {
        if (action === 'open-note') {
            openStickyFromDataset(data, 'view');
        }

        if (action === 'edit-note') {
            openStickyFromDataset(data, 'edit');
        }

        if (action === 'delete-note' && window.confirm('Delete this note?')) {
            router.delete(`${base}/meeting-notes/${data.id}`, { preserveScroll: true, onSuccess: () => setNoteReload((value) => value + 1) });
        }
    }

    function changeStatus(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const selectedLabel = next_statuses.find((s) => s.key === statusForm.data.status)?.label ?? statusForm.data.status;
        statusForm.post(`${base}/status`, {
            preserveScroll: true,
            onSuccess: () => {
                statusForm.reset();
                setJustUpdatedStatus(selectedLabel);
                setTimeout(() => setJustUpdatedStatus(null), 6000);
            },
        });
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
                            <Detail label="Scope">
                                {meeting.crm ? (
                                    <Link href={meeting.crm.url} className="font-semibold text-primary hover:underline">
                                        {meeting.crm.label}
                                    </Link>
                                ) : (
                                    meeting.project?.label ?? meeting.unit ?? '—'
                                )}
                            </Detail>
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
                            {justUpdatedStatus && (
                                <div className="mb-4 flex items-center gap-2.5 rounded-xl border border-emerald-600/25 bg-emerald-500/10 p-3 text-sm font-semibold text-emerald-800 dark:text-emerald-400 animate-in fade-in slide-in-from-top-1" role="status">
                                    <CheckCircle2 className="size-4.5 shrink-0 text-emerald-600" />
                                    <span>Status successfully updated to &ldquo;{justUpdatedStatus}&rdquo;!</span>
                                </div>
                            )}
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
                                        <input id="reason" className={inputClass} value={statusForm.data.reason} onChange={(e) => statusForm.setData('reason', event.target.value)} />
                                    </Field>
                                </div>
                                <div>
                                    <button type="submit" className={primaryButton} disabled={statusForm.processing || statusForm.data.status === ''}>
                                        {statusForm.processing ? (
                                            <span className="inline-flex items-center gap-2">
                                                <span className="size-3.5 animate-spin rounded-full border-2 border-white border-t-transparent" />
                                                Updating status...
                                            </span>
                                        ) : (
                                            'Change status'
                                        )}
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                </>
            )}

            {tab === 'notes' && (
                <>
                    {(can.manageNotes || agendaRows.length > 0) && (
                        <Card title="Agenda">
                            {can.manageNotes ? (
                                <form onSubmit={saveAgenda} className="space-y-3" noValidate>
                                    <div className="overflow-hidden rounded-xl border border-border bg-card">
                                        <table className="w-full text-sm">
                                            <thead className="border-b border-border bg-muted/40 text-left text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="w-12 px-3 py-2.5">#</th>
                                                    <th className="min-w-[40%] px-3 py-2.5">Topic</th>
                                                    <th className="px-3 py-2.5">Decision</th>
                                                    <th className="w-12 px-3 py-2.5" />
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {agendaRows.length === 0 && (
                                                    <tr>
                                                        <td colSpan={4} className="px-3 py-8 text-center text-muted-foreground">
                                                            No topics yet. Add what you plan to cover — decisions stay on each row.
                                                        </td>
                                                    </tr>
                                                )}
                                                {agendaRows.map((row, index) => (
                                                    <tr key={row.key} className="border-t border-border/80">
                                                        <td className="px-3 py-2 align-top text-muted-foreground">{index + 1}</td>
                                                        <td className="px-3 py-2 align-top">
                                                            <input
                                                                className={cn(inputClass, 'bg-background')}
                                                                value={row.topic}
                                                                placeholder="Topic to discuss"
                                                                aria-label={`Topic ${index + 1}`}
                                                                onChange={(e) => {
                                                                    const value = e.target.value;
                                                                    setAgendaRows((rows) => rows.map((item, i) => (i === index ? { ...item, topic: value } : item)));
                                                                }}
                                                            />
                                                            {agendaForm.errors[`items.${index}.topic`] && (
                                                                <p className="mt-1 text-xs text-red-600">{agendaForm.errors[`items.${index}.topic`]}</p>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 align-top">
                                                            <input
                                                                className={cn(inputClass, 'bg-background')}
                                                                value={row.decision}
                                                                placeholder="Optional — what was decided"
                                                                aria-label={`Decision for topic ${index + 1}`}
                                                                onChange={(e) => {
                                                                    const value = e.target.value;
                                                                    setAgendaRows((rows) => rows.map((item, i) => (i === index ? { ...item, decision: value } : item)));
                                                                }}
                                                            />
                                                        </td>
                                                        <td className="px-3 py-2 align-top text-right">
                                                            <button
                                                                type="button"
                                                                className="inline-grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-red-50 hover:text-red-600"
                                                                aria-label={`Remove topic ${index + 1}`}
                                                                onClick={() => setAgendaRows((rows) => rows.filter((_, i) => i !== index))}
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <button type="button" className={linkButton} onClick={addAgendaRow}>
                                            <Plus className="mr-1 inline size-4" />
                                            Add topic
                                        </button>
                                        <button type="submit" className={primaryButton} disabled={agendaForm.processing}>
                                            Save agenda
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <div className="overflow-hidden rounded-xl border border-border bg-card">
                                    <table className="w-full text-sm">
                                        <thead className="border-b border-border bg-muted/40 text-left text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                            <tr>
                                                <th className="w-12 px-3 py-2.5">#</th>
                                                <th className="min-w-[40%] px-3 py-2.5">Topic</th>
                                                <th className="px-3 py-2.5">Decision</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {agendaRows.length === 0 && (
                                                <tr>
                                                    <td colSpan={3} className="px-3 py-8 text-center text-muted-foreground">No agenda topics.</td>
                                                </tr>
                                            )}
                                            {agendaRows.map((row, index) => (
                                                <tr key={row.key} className="border-t border-border/80">
                                                    <td className="px-3 py-3 text-muted-foreground">{index + 1}</td>
                                                    <td className="px-3 py-3 font-medium text-foreground">{row.topic}</td>
                                                    <td className="px-3 py-3 text-muted-foreground">{row.decision || '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Card>
                    )}

                    {(can.viewNotes || can.createNote) && (
                        <Card
                            title="Sticky notes"
                            description="Author-owned discussion notes. Click a note to open it. Different from the agenda above."
                        >
                            {can.createNote && (
                                <div className="mb-4">
                                    <button
                                        type="button"
                                        className={primaryButton}
                                        onClick={() => {
                                            noteForm.reset();
                                            setStickyNote({
                                                id: null,
                                                title: '',
                                                body: '',
                                                author: '',
                                                written: '',
                                                canEdit: true,
                                                mode: 'create',
                                            });
                                        }}
                                    >
                                        <Plus className="mr-1 inline size-4" />
                                        New sticky note
                                    </button>
                                </div>
                            )}
                            <YajraTable
                                ajaxUrl={`${base}/meeting-notes/data`}
                                columns={noteColumns}
                                order={null}
                                variant="cards"
                                reloadKey={noteReload}
                                onAction={onNoteAction}
                                emptyMessage="No sticky notes yet."
                                searchPlaceholder="Search notes"
                            />
                        </Card>
                    )}

                    <StickyNoteDialog
                        open={stickyNote !== null}
                        note={stickyNote}
                        processing={noteForm.processing}
                        errors={noteForm.errors}
                        onOpenChange={(open) => {
                            if (!open) {
                                setStickyNote(null);
                                noteForm.reset();
                                noteForm.clearErrors();
                            }
                        }}
                        onChange={(patch) => setStickyNote((current) => (current ? { ...current, ...patch } : current))}
                        onSave={saveStickyNote}
                        onEdit={() => setStickyNote((current) => (current ? { ...current, mode: 'edit' } : current))}
                    />
                </>
            )}

            {tab === 'actions' && (
                <>
                    <Card
                        title="Action items"
                        description={
                            canPromoteToTask
                                ? meeting.project
                                    ? `Promoting an action item creates a task in project "${meeting.project.label}" (assignee must be a project member or left unassigned).`
                                    : `Promoting an action item creates a department task in "${meeting.unit}".`
                                : can.createTask && !meeting.project && !meeting.unit
                                  ? 'Link this meeting to a project or organizational unit to promote action items into tasks.'
                                  : undefined
                        }
                    >
                        {promoteError && (
                            <div
                                role="alert"
                                className="mb-4 flex items-start justify-between gap-3 rounded-xl border border-rose-300 bg-rose-50/90 px-3.5 py-3 text-xs text-rose-900"
                            >
                                <div className="flex items-start gap-2.5">
                                    <AlertCircle className="mt-0.5 size-4 shrink-0 text-rose-600" />
                                    <div>
                                        <p className="font-semibold text-rose-950">Could not create task</p>
                                        <p className="mt-0.5 text-rose-800">{promoteError}</p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setPromoteError(null)}
                                    className="rounded p-0.5 text-rose-700 hover:bg-rose-100"
                                    aria-label="Dismiss error"
                                >
                                    <X className="size-3.5" />
                                </button>
                            </div>
                        )}

                        {promoteSuccess && (
                            <div
                                role="status"
                                className="mb-4 flex items-center gap-2.5 rounded-xl border border-emerald-600/25 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-semibold text-emerald-800"
                            >
                                <CheckCircle2 className="size-4 shrink-0 text-emerald-600" />
                                <span>{promoteSuccess}</span>
                            </div>
                        )}

                        {can.manageActionItems && can.createTask && !meeting.project && !meeting.unit && (
                            <div className="mb-4 flex items-center gap-2 rounded-xl border border-border bg-muted/40 px-3.5 py-2.5 text-xs text-muted-foreground">
                                <Info className="size-4 shrink-0 text-primary" />
                                <span>
                                    Task creation is hidden because this meeting is not linked to a project or organizational unit.
                                </span>
                            </div>
                        )}

                        <div className="overflow-hidden rounded-xl border border-border bg-card">
                            <table className="w-full text-sm">
                                <thead className="border-b border-border bg-muted/40 text-left text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                    <tr>
                                        <th className="min-w-[28%] px-3 py-2.5">Action</th>
                                        <th className="px-3 py-2.5">Owner</th>
                                        <th className="px-3 py-2.5">Due</th>
                                        <th className="px-3 py-2.5">Status</th>
                                        <th className="px-3 py-2.5">Task</th>
                                        {can.manageActionItems && <th className="w-36 px-3 py-2.5 text-right"> </th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {action_items.length === 0 && (
                                        <tr>
                                            <td colSpan={can.manageActionItems ? 6 : 5} className="px-3 py-8 text-center text-muted-foreground">
                                                No action items yet.
                                            </td>
                                        </tr>
                                    )}
                                    {action_items.map((item) => (
                                        <tr key={item.id} className="border-t border-border/80">
                                            <td className="px-3 py-3 align-top">
                                                <div className="font-medium text-foreground">{item.title}</div>
                                                {item.notes && <div className="mt-0.5 text-xs text-muted-foreground">{item.notes}</div>}
                                            </td>
                                            <td className="px-3 py-3 align-top text-muted-foreground">{item.owner || '—'}</td>
                                            <td className="px-3 py-3 align-top whitespace-nowrap text-muted-foreground">{item.due_date || '—'}</td>
                                            <td className="px-3 py-3 align-top">
                                                <Badge tone={actionItemStatusTone(item.status)}>{humanize(item.status)}</Badge>
                                            </td>
                                            <td className="px-3 py-3 align-top">
                                                {item.task ? (
                                                    <Link href={`/tasks/${item.task.id}`} className={linkButton}>
                                                        {item.task.label}
                                                    </Link>
                                                ) : (
                                                    <span className="text-muted-foreground">—</span>
                                                )}
                                            </td>
                                            {can.manageActionItems && (
                                                <td className="px-3 py-3 align-top">
                                                    <div className="flex flex-wrap items-center justify-end gap-1">
                                                        {!item.terminal && (
                                                            <button
                                                                type="button"
                                                                title="Mark done"
                                                                aria-label="Mark done"
                                                                className="inline-grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-secondary hover:text-primary"
                                                                onClick={() => router.put(`${base}/action-items/${item.id}`, { title: item.title, notes: item.notes ?? '', owner_user_id: item.owner_user_id ?? '', due_date: item.due_date ?? '', status: 'done' }, { preserveScroll: true })}
                                                            >
                                                                <Check className="size-4" />
                                                            </button>
                                                        )}
                                                        {!item.task && canPromoteToTask && (
                                                            <button
                                                                type="button"
                                                                disabled={promotingId !== null}
                                                                title={
                                                                    meeting.project
                                                                        ? `Create a task in project "${meeting.project.label}"`
                                                                        : `Create a department task in "${meeting.unit}"`
                                                                }
                                                                className="rounded-lg px-2 py-1 text-xs font-semibold text-primary hover:bg-secondary disabled:opacity-50"
                                                                onClick={() => promoteActionItem(item.id)}
                                                            >
                                                                {promotingId === item.id ? 'Creating…' : 'Create task'}
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            title="Remove"
                                                            aria-label="Remove action item"
                                                            className="inline-grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-red-50 hover:text-red-600"
                                                            onClick={() => {
                                                                if (window.confirm('Remove this action item?')) {
                                                                    router.delete(`${base}/action-items/${item.id}`, { preserveScroll: true });
                                                                }
                                                            }}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {can.manageActionItems && (
                            <form onSubmit={addAction} className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" noValidate>
                                <div className="sm:col-span-2 lg:col-span-4">
                                    <Field label="New action" htmlFor="action_title" error={actionForm.errors.title}>
                                        <input id="action_title" className={inputClass} placeholder="What needs to be done?" value={actionForm.data.title} onChange={(e) => actionForm.setData('title', e.target.value)} />
                                    </Field>
                                </div>
                                <Field label="Owner" htmlFor="action_owner">
                                    <SearchableSelect
                                        id="action_owner"
                                        options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={actionForm.data.owner_user_id}
                                        onChange={(val) => actionForm.setData('owner_user_id', val)}
                                        placeholder="Unassigned"
                                        searchPlaceholder="Search people…"
                                        clearable
                                    />
                                </Field>
                                <Field label="Due date" htmlFor="action_due">
                                    <input id="action_due" type="date" className={inputClass} value={actionForm.data.due_date} onChange={(e) => actionForm.setData('due_date', e.target.value)} />
                                </Field>
                                <Field label="Notes" htmlFor="action_notes">
                                    <input id="action_notes" className={inputClass} value={actionForm.data.notes} onChange={(e) => actionForm.setData('notes', e.target.value)} />
                                </Field>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={actionForm.processing || actionForm.data.title.trim() === ''}>
                                        <Plus className="mr-1 inline size-4" />
                                        Add
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'files' && (
                <>
                    <Card title="Files" description={`Allowed: ${attachment_rules.mimes.join(', ')} · up to ${Math.round(attachment_rules.max_kb / 1024)} MB`}>
                        <div className="overflow-hidden rounded-xl border border-border bg-card">
                            <table className="w-full text-sm">
                                <thead className="border-b border-border bg-muted/40 text-left text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                    <tr>
                                        <th className="min-w-[40%] px-3 py-2.5">File</th>
                                        <th className="px-3 py-2.5">Size</th>
                                        <th className="px-3 py-2.5">Uploaded by</th>
                                        <th className="w-28 px-3 py-2.5 text-right"> </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {attachments.length === 0 && (
                                        <tr>
                                            <td colSpan={4} className="px-3 py-8 text-center text-muted-foreground">
                                                No files attached yet.
                                            </td>
                                        </tr>
                                    )}
                                    {attachments.map((a) => (
                                        <tr key={a.id} className="border-t border-border/80">
                                            <td className="px-3 py-3 align-top">
                                                <div className="font-medium text-foreground">{a.title}</div>
                                                <div className="mt-0.5 text-xs text-muted-foreground">{a.original_name}</div>
                                            </td>
                                            <td className="px-3 py-3 align-top whitespace-nowrap text-muted-foreground">{fileSize(a.size)}</td>
                                            <td className="px-3 py-3 align-top text-muted-foreground">{a.uploaded_by || '—'}</td>
                                            <td className="px-3 py-3 align-top">
                                                <div className="flex items-center justify-end gap-1">
                                                    <a
                                                        href={`${base}/attachments/${a.id}/download`}
                                                        title="Download"
                                                        aria-label={`Download ${a.title}`}
                                                        className="inline-grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-secondary hover:text-primary"
                                                    >
                                                        <Download className="size-4" />
                                                    </a>
                                                    {can.manageAttachments && (
                                                        <button
                                                            type="button"
                                                            title="Remove"
                                                            aria-label={`Remove ${a.title}`}
                                                            className="inline-grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-red-50 hover:text-red-600"
                                                            onClick={() => router.delete(`${base}/attachments/${a.id}`, { preserveScroll: true })}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {can.manageAttachments && (
                            <form
                                className="mt-4 grid gap-3 sm:grid-cols-3"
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
                                        {
                                            forceFormData: true,
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                setAttachmentTitle('');
                                                if (fileInput) {
                                                    fileInput.value = '';
                                                }
                                            },
                                        },
                                    );
                                }}
                            >
                                <Field label="Title" htmlFor="attachment_title">
                                    <input id="attachment_title" className={inputClass} placeholder="Optional display name" value={attachmentTitle} onChange={(e) => setAttachmentTitle(e.target.value)} />
                                </Field>
                                <Field label="File" htmlFor="attachment_file">
                                    <input
                                        id="attachment_file"
                                        type="file"
                                        className={inputClass}
                                        accept={attachment_rules.mimes.map((m) => `.${m}`).join(',')}
                                    />
                                </Field>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton}>
                                        Upload
                                    </button>
                                </div>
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
