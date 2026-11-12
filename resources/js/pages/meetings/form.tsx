import { FormEvent, useMemo, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import {
    Building2,
    Calendar,
    Check,
    Clock,
    FileText,
    FolderKanban,
    MapPin,
    Plus,
    ShieldCheck,
    Trash2,
    UserCheck,
    Users,
} from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableSelect } from '../../components/common/searchable-select';
import { Field, dangerButton, inputClass, linkButton, primaryButton, selectClass, textareaClass } from '../../components/access/ui';
import MiniCalendar from '../../components/common/mini-calendar';
import { humanize } from '../../lib/projects';
import { cn } from '../../lib/utils';

type FormProps = {
    meeting: {
        id: number;
        title: string;
        description: string | null;
        starts_at: string | null;
        ends_at: string | null;
        location: string | null;
        organizational_unit_id: number | null;
        project_id: number | null;
        organizer_user_id: number | null;
        agenda: string | null;
        notes: string | null;
        decisions: string | null;
        participants: { user_id: number; role: string }[];
    } | null;
    defaults: {
        project_id: number | null;
        organizational_unit_id: number | null;
        organizer_user_id: number;
        starts_at: string;
        ends_at: string;
    };
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    users: { id: number; label: string }[];
    participant_roles: string[];
};

type ParticipantRow = { user_id: string; role: string };

const DURATIONS = [15, 30, 45, 60, 90, 120, 180];

const pad2 = (value: number) => String(value).padStart(2, '0');

/** Half-hour slots from 07:00 to 19:30, plus the current start time when it is off the grid. */
function slotsFor(current: string): string[] {
    const slots = new Set<string>();

    for (let minutes = 7 * 60; minutes <= 19 * 60 + 30; minutes += 30) {
        slots.add(`${pad2(Math.floor(minutes / 60))}:${pad2(minutes % 60)}`);
    }

    if (current !== '') {
        slots.add(current);
    }

    return [...slots].sort();
}

const toMinutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

/** 'YYYY-MM-DDTHH:mm' plus a number of minutes, as the same format (local time, no time zones involved). */
function addMinutes(date: string, time: string, minutes: number): string {
    const result = new Date(`${date}T${time}:00`);
    result.setMinutes(result.getMinutes() + minutes);

    return `${result.getFullYear()}-${pad2(result.getMonth() + 1)}-${pad2(result.getDate())}T${pad2(result.getHours())}:${pad2(result.getMinutes())}`;
}

/**
 * Pick the day on a calendar, then the start time and duration length.
 */
function SchedulePicker({
    startsAt,
    endsAt,
    onChange,
    errors,
}: {
    startsAt: string;
    endsAt: string;
    onChange: (startsAt: string, endsAt: string) => void;
    errors: { starts_at?: string; ends_at?: string };
}) {
    const date = startsAt.slice(0, 10);
    const time = startsAt.slice(11, 16);
    const length = startsAt && endsAt ? Math.max(15, Math.round((new Date(endsAt).getTime() - new Date(startsAt).getTime()) / 60000)) : 60;
    const lengths = DURATIONS.includes(length) ? DURATIONS : [...DURATIONS, length].sort((a, b) => a - b);

    function update(nextDate: string, nextTime: string, nextLength: number) {
        onChange(`${nextDate}T${nextTime}`, addMinutes(nextDate, nextTime, nextLength));
    }

    return (
        <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-900">
                <Calendar className="size-3.5" />
                <span>Meeting Schedule & Duration</span>
            </div>

            <div className="grid gap-6 md:grid-cols-2">
                <div className="rounded-xl border border-border bg-card p-3 shadow-xs">
                    <MiniCalendar value={date} onChange={(next) => update(next, time || '09:00', length)} />
                </div>

                <div className="space-y-4">
                    <div>
                        <p className="mb-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                            {date ? new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' }) : 'Pick a Date'} · Start Time
                        </p>
                        <div className="grid grid-cols-4 gap-1.5 max-h-48 overflow-y-auto p-0.5">
                            {slotsFor(time).map((slot) => (
                                <button
                                    key={slot}
                                    type="button"
                                    aria-pressed={slot === time}
                                    onClick={() => update(date || startsAt.slice(0, 10), slot, length)}
                                    className={cn(
                                        'rounded-lg border px-1 py-1.5 text-center text-xs font-semibold transition-all focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none',
                                        slot === time
                                            ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    {slot}
                                </button>
                            ))}
                        </div>
                    </div>

                    <Field label="Meeting Length" htmlFor="meeting_length">
                        <select
                            id="meeting_length"
                            className={selectClass}
                            value={length}
                            onChange={(e) => update(date, time || '09:00', Number(e.target.value))}
                        >
                            {lengths.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {minutes < 60
                                        ? `${minutes} minutes`
                                        : minutes % 60 === 0
                                          ? `${minutes / 60} hour${minutes === 60 ? '' : 's'}`
                                          : `${Math.floor(minutes / 60)} h ${minutes % 60} min`}
                                </option>
                            ))}
                        </select>
                    </Field>

                    {startsAt && endsAt && (
                        <div className="flex items-center gap-2 rounded-xl bg-blue-100/80 px-3.5 py-2.5 text-xs font-bold text-blue-900">
                            <Clock className="size-4 shrink-0 text-blue-700" />
                            <span>
                                {time} to {endsAt.slice(11, 16)} ({length < 60 ? `${length} mins` : `${length / 60}h`})
                                {toMinutes(endsAt.slice(11, 16)) <= toMinutes(time) && endsAt.slice(0, 10) === date ? ' · Please verify end time' : ''}
                            </span>
                        </div>
                    )}

                    {(errors.starts_at || errors.ends_at) && (
                        <p role="alert" className="text-sm font-medium text-destructive">
                            {errors.starts_at ?? errors.ends_at}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}

export default function MeetingForm() {
    const { meeting, defaults, units, projects, users, participant_roles } = usePage<FormProps>().props;
    const creating = meeting === null;

    const form = useForm({
        title: meeting?.title ?? '',
        description: meeting?.description ?? '',
        starts_at: meeting?.starts_at ?? defaults.starts_at,
        ends_at: meeting?.ends_at ?? defaults.ends_at,
        location: meeting?.location ?? '',
        organizational_unit_id: meeting?.organizational_unit_id
            ? String(meeting.organizational_unit_id)
            : defaults.organizational_unit_id
              ? String(defaults.organizational_unit_id)
              : '',
        project_id: meeting?.project_id ? String(meeting.project_id) : defaults.project_id ? String(defaults.project_id) : '',
        organizer_user_id: meeting?.organizer_user_id ? String(meeting.organizer_user_id) : String(defaults.organizer_user_id),
        agenda: meeting?.agenda ?? '',
        notes: meeting?.notes ?? '',
        decisions: meeting?.decisions ?? '',
        participants: (meeting?.participants ?? []).map((p) => ({ user_id: String(p.user_id), role: p.role })) as ParticipantRow[],
    });

    const [scope, setScope] = useState<'unit' | 'project'>(form.data.project_id ? 'project' : 'unit');

    function setScopeMode(next: 'unit' | 'project') {
        setScope(next);
        if (next === 'unit') {
            form.setData('project_id', '');
        } else {
            form.setData('organizational_unit_id', '');
        }
    }

    function addParticipant() {
        form.setData('participants', [...form.data.participants, { user_id: '', role: 'required' }]);
    }

    function updateParticipant(index: number, patch: Partial<ParticipantRow>) {
        form.setData(
            'participants',
            form.data.participants.map((p, i) => (i === index ? { ...p, ...patch } : p)),
        );
    }

    function removeParticipant(index: number) {
        form.setData('participants', form.data.participants.filter((_, i) => i !== index));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const payload = {
            ...form.data,
            organizational_unit_id: scope === 'unit' ? form.data.organizational_unit_id : '',
            project_id: scope === 'project' ? form.data.project_id : '',
            participants: form.data.participants.filter((p) => p.user_id !== ''),
        };

        if (creating) {
            form.transform(() => payload);
            form.post('/meetings');
        } else {
            form.transform(() => payload);
            form.put(`/meetings/${meeting.id}`);
        }
    }

    const title = creating ? 'Schedule Meeting' : `Edit: ${meeting.title}`;

    return (
        <AccessShell title={creating ? 'New meeting' : `Edit: ${meeting.title}`} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Meetings', href: '/meetings' },
                    { label: creating ? 'New meeting' : `Edit: ${meeting.title}` },
                ]}
                title={title}
                description="Coordinate meeting schedules, assign attendee roles, specify organizational scope, and establish clear agendas."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/meetings' : `/meetings/${meeting.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Schedule meeting' : 'Save meeting'}
                processing={form.processing}
            >
                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 01: MEETING SCOPE & ORGANIZATIONAL CONTEXT                   */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="01 · Scope & Organizational Context"
                    description="Define the meeting title, primary organizer, physical or virtual location, and link it to a project or department."
                    icon={<span className="font-mono text-xs font-black">01</span>}
                >
                    <div className="space-y-6">
                        {/* Scope Selection Cards */}
                        <div className="grid gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                onClick={() => setScopeMode('unit')}
                                className={`flex cursor-pointer flex-col rounded-2xl border p-4 text-left transition-all ${
                                    scope === 'unit'
                                        ? 'border-primary bg-primary/5 ring-2 ring-primary/20 shadow-xs'
                                        : 'border-border bg-card hover:bg-muted/40'
                                }`}
                            >
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded-xl bg-primary/10 p-2 text-primary">
                                            <Building2 className="size-4" />
                                        </div>
                                        <span className="font-bold text-foreground text-sm">Department / Unit Meeting</span>
                                    </div>
                                    {scope === 'unit' && <Check className="size-4 stroke-[2.5] text-primary" />}
                                </div>
                                <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                    General team meeting, standup, or department-level synchronization.
                                </span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setScopeMode('project')}
                                className={`flex cursor-pointer flex-col rounded-2xl border p-4 text-left transition-all ${
                                    scope === 'project'
                                        ? 'border-primary bg-primary/5 ring-2 ring-primary/20 shadow-xs'
                                        : 'border-border bg-card hover:bg-muted/40'
                                }`}
                            >
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded-xl bg-emerald-500/10 p-2 text-emerald-600">
                                            <FolderKanban className="size-4" />
                                        </div>
                                        <span className="font-bold text-foreground text-sm">Project Meeting</span>
                                    </div>
                                    {scope === 'project' && <Check className="size-4 stroke-[2.5] text-emerald-600" />}
                                </div>
                                <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                    Dedicated working session tied to an active operational project.
                                </span>
                            </button>
                        </div>

                        {/* Meeting Definition Well */}
                        <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-4">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-primary">
                                <FileText className="size-3.5" />
                                <span>Meeting Definition & Details</span>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Meeting Title"
                                    htmlFor="title"
                                    error={form.errors.title}
                                    hint="A clear, concise title explaining the purpose of the meeting."
                                    required
                                    className="sm:col-span-2"
                                >
                                    <input
                                        id="title"
                                        className={`${inputClass} font-medium`}
                                        placeholder="e.g. Q4 Milestone Review & Cross-Functional Alignment"
                                        value={form.data.title}
                                        onChange={(e) => form.setData('title', e.target.value)}
                                        required
                                    />
                                </Field>

                                <Field
                                    label="Description / Objective"
                                    htmlFor="description"
                                    error={form.errors.description}
                                    hint="Brief context on expected outcomes and discussion objectives."
                                    className="sm:col-span-2"
                                >
                                    <textarea
                                        id="description"
                                        rows={2}
                                        className={textareaClass}
                                        placeholder="Outline high-level goals and what attendees should prepare in advance…"
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                    />
                                </Field>

                                <Field
                                    label="Location / Conference Link"
                                    htmlFor="location"
                                    error={form.errors.location}
                                    hint="Physical room (e.g. Boardroom 2A) or video URL (Google Meet / Zoom)."
                                >
                                    <div className="relative">
                                        <input
                                            id="location"
                                            className={inputClass}
                                            placeholder="e.g. Conference Room 3B or https://meet.google.com/xyz"
                                            value={form.data.location}
                                            onChange={(e) => form.setData('location', e.target.value)}
                                        />
                                    </div>
                                </Field>

                                <Field
                                    label="Lead Organizer"
                                    htmlFor="organizer_user_id"
                                    error={form.errors.organizer_user_id}
                                    hint="The team member hosting and facilitating the session."
                                >
                                    <SearchableSelect
                                        id="organizer_user_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={form.data.organizer_user_id}
                                        onChange={(val) => form.setData('organizer_user_id', val)}
                                        placeholder="Select organizer…"
                                        searchPlaceholder="Search people…"
                                        hasError={Boolean(form.errors.organizer_user_id)}
                                    />
                                </Field>

                                {scope === 'unit' ? (
                                    <Field
                                        label="Department / Unit"
                                        htmlFor="organizational_unit_id"
                                        error={form.errors.organizational_unit_id}
                                        hint="The department hosting this meeting."
                                        required
                                        className="sm:col-span-2"
                                    >
                                        <select
                                            id="organizational_unit_id"
                                            className={selectClass}
                                            value={form.data.organizational_unit_id}
                                            onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                            required
                                        >
                                            <option value="">Choose a department unit…</option>
                                            {units.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                ) : (
                                    <Field
                                        label="Project Association"
                                        htmlFor="project_id"
                                        error={form.errors.project_id}
                                        hint="The operational project this session contributes to."
                                        required
                                        className="sm:col-span-2"
                                    >
                                        <select
                                            id="project_id"
                                            className={selectClass}
                                            value={form.data.project_id}
                                            onChange={(e) => form.setData('project_id', e.target.value)}
                                            required
                                        >
                                            <option value="">Choose an active project…</option>
                                            {projects.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}
                            </div>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 02: DATE, TIME & SCHEDULE                                   */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="02 · Date, Time & Schedule"
                    description="Select the meeting date, start time, and planned duration."
                    icon={<span className="font-mono text-xs font-black">02</span>}
                >
                    <SchedulePicker
                        startsAt={form.data.starts_at}
                        endsAt={form.data.ends_at}
                        onChange={(startsAt, endsAt) => form.setData((data) => ({ ...data, starts_at: startsAt, ends_at: endsAt }))}
                        errors={{ starts_at: form.errors.starts_at, ends_at: form.errors.ends_at }}
                    />
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 03: PARTICIPANTS & ATTENDEE ROLES                            */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="03 · Participants & Attendee Roster"
                    description="Invite team members and designate whether their attendance is required or optional."
                    icon={<span className="font-mono text-xs font-black">03</span>}
                >
                    <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-4">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                <Users className="size-3.5" />
                                <span>Invited Participants ({form.data.participants.length})</span>
                            </div>
                            <button
                                type="button"
                                onClick={addParticipant}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-border bg-slate-50 px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted transition-all"
                            >
                                <Plus className="size-3.5" />
                                <span>Add Participant</span>
                            </button>
                        </div>

                        {form.data.participants.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-border/80 py-6 text-center text-xs text-muted-foreground">
                                No participants invited yet. Click <strong>&quot;Add Participant&quot;</strong> to add attendees.
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {form.data.participants.map((p, index) => (
                                    <div
                                        key={index}
                                        className="grid items-end gap-3 rounded-xl border border-border/70 bg-slate-50/50 p-3 sm:grid-cols-[1fr_180px_auto]"
                                    >
                                        <Field label={`Participant ${index + 1}`} htmlFor={`p_user_${index}`}>
                                            <SearchableSelect
                                                id={`p_user_${index}`}
                                                options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                                value={p.user_id}
                                                onChange={(val) => updateParticipant(index, { user_id: val })}
                                                placeholder="Choose person…"
                                                searchPlaceholder="Search attendees…"
                                                clearable
                                            />
                                        </Field>

                                        <Field label="Attendance Role" htmlFor={`p_role_${index}`}>
                                            <select
                                                id={`p_role_${index}`}
                                                className={selectClass}
                                                value={p.role}
                                                onChange={(e) => updateParticipant(index, { role: e.target.value })}
                                            >
                                                {participant_roles.map((r) => (
                                                    <option key={r} value={r}>
                                                        {humanize(r)} Attendee
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>

                                        <div className="flex items-center justify-end pb-1.5">
                                            <button
                                                type="button"
                                                onClick={() => removeParticipant(index)}
                                                className="rounded-lg p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all"
                                                title="Remove participant"
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 04: AGENDA & DISCUSSION TOPICS                               */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="04 · Agenda & Discussion Topics"
                    description="Outline agenda items, timing, and talking points for the session."
                    icon={<span className="font-mono text-xs font-black">04</span>}
                >
                    <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-4">
                        <Field
                            label="Meeting Agenda & Topics"
                            htmlFor="agenda"
                            error={form.errors.agenda}
                            hint="Itemized list of topics to be covered during the meeting."
                        >
                            <textarea
                                id="agenda"
                                rows={5}
                                className={textareaClass}
                                placeholder="1. Opening & Review of Previous Action Items (10 min)&#10;2. Current Progress & Deliverable Status (20 min)&#10;3. Identified Risks and Blockers (15 min)&#10;4. Next Steps & Action Assignment (15 min)"
                                value={form.data.agenda}
                                onChange={(e) => form.setData('agenda', e.target.value)}
                            />
                        </Field>

                        {!creating && (
                            <div className="grid gap-4 sm:grid-cols-2 pt-2 border-t border-border/70">
                                <Field
                                    label="Meeting Notes & Minutes"
                                    htmlFor="notes"
                                    error={form.errors.notes}
                                    hint="Discussion points recorded during or after the session."
                                >
                                    <textarea
                                        id="notes"
                                        rows={4}
                                        className={textareaClass}
                                        placeholder="Record key talking points, discussion summaries, and updates…"
                                        value={form.data.notes}
                                        onChange={(e) => form.setData('notes', e.target.value)}
                                    />
                                </Field>

                                <Field
                                    label="Key Decisions Agreed"
                                    htmlFor="decisions"
                                    error={form.errors.decisions}
                                    hint="Formal decisions and agreements reached by attendees."
                                >
                                    <textarea
                                        id="decisions"
                                        rows={4}
                                        className={textareaClass}
                                        placeholder="Outline final decisions, adopted motions, and agreed directions…"
                                        value={form.data.decisions}
                                        onChange={(e) => form.setData('decisions', e.target.value)}
                                    />
                                </Field>
                            </div>
                        )}
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
