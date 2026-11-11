import { FormEvent, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableSelect } from '../../components/common/searchable-select';
import { Field, dangerButton, inputClass, linkButton } from '../../components/access/ui';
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
 * Pick the day on a calendar, then the start time and length (Figma "Schedule a meeting").
 * It still writes the same starts_at / ends_at values the form always sent.
 */
function SchedulePicker({ startsAt, endsAt, onChange, errors }: { startsAt: string; endsAt: string; onChange: (startsAt: string, endsAt: string) => void; errors: { starts_at?: string; ends_at?: string } }) {
    const date = startsAt.slice(0, 10);
    const time = startsAt.slice(11, 16);
    const length = startsAt && endsAt ? Math.max(15, Math.round((new Date(endsAt).getTime() - new Date(startsAt).getTime()) / 60000)) : 60;
    const lengths = DURATIONS.includes(length) ? DURATIONS : [...DURATIONS, length].sort((a, b) => a - b);

    function update(nextDate: string, nextTime: string, nextLength: number) {
        onChange(`${nextDate}T${nextTime}`, addMinutes(nextDate, nextTime, nextLength));
    }

    return (
        <div className="grid gap-6 rounded-xl border border-border p-5 md:grid-cols-2">
            <MiniCalendar value={date} onChange={(next) => update(next, time || '09:00', length)} />

            <div className="space-y-4">
                <div>
                    <p className="mb-2 text-sm font-semibold">
                        {date ? new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' }) : 'Pick a day'} · pick a time
                    </p>
                    <div className="grid grid-cols-4 gap-2">
                        {slotsFor(time).map((slot) => (
                            <button
                                key={slot}
                                type="button"
                                aria-pressed={slot === time}
                                onClick={() => update(date || startsAt.slice(0, 10), slot, length)}
                                className={cn(
                                    'rounded-lg border px-0 py-2 text-center text-[13px] font-semibold transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                                    slot === time ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-card hover:bg-secondary',
                                )}
                            >
                                {slot}
                            </button>
                        ))}
                    </div>
                </div>

                <div>
                    <label htmlFor="meeting_length" className="mb-1.5 block text-sm font-semibold">
                        Length
                    </label>
                    <select id="meeting_length" className={inputClass} value={length} onChange={(e) => update(date, time || '09:00', Number(e.target.value))}>
                        {lengths.map((minutes) => (
                            <option key={minutes} value={minutes}>
                                {minutes < 60 ? `${minutes} minutes` : minutes % 60 === 0 ? `${minutes / 60} hour${minutes === 60 ? '' : 's'}` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`}
                            </option>
                        ))}
                    </select>
                </div>

                {startsAt && endsAt && (
                    <p className="rounded-lg bg-secondary px-3 py-2.5 text-sm font-semibold text-secondary-foreground">
                        {time} to {endsAt.slice(11, 16)}
                        {toMinutes(endsAt.slice(11, 16)) <= toMinutes(time) && endsAt.slice(0, 10) === date ? ' (check the end time)' : ''}
                    </p>
                )}
                {(errors.starts_at || errors.ends_at) && (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.starts_at ?? errors.ends_at}
                    </p>
                )}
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

    return (
        <AccessShell title={creating ? 'New meeting' : `Edit: ${meeting.title}`} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Meetings', href: '/meetings' }, { label: creating ? 'New meeting' : `Edit: ${meeting.title}` }]}
                title={creating ? 'New meeting' : `Edit: ${meeting.title}`}
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/meetings' : `/meetings/${meeting.id}`}
                submitLabel={creating ? 'Create meeting' : 'Save meeting'}
                processing={form.processing}
            >
                <FormSection title="Meeting">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Field label="Title" htmlFor="title" error={form.errors.title}>
                                <input id="title" className={inputClass} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="description" error={form.errors.description}>
                                <textarea id="description" rows={2} className={inputClass} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <SchedulePicker
                                startsAt={form.data.starts_at}
                                endsAt={form.data.ends_at}
                                onChange={(startsAt, endsAt) => form.setData((data) => ({ ...data, starts_at: startsAt, ends_at: endsAt }))}
                                errors={{ starts_at: form.errors.starts_at, ends_at: form.errors.ends_at }}
                            />
                        </div>
                        <Field label="Location / link" htmlFor="location" error={form.errors.location}>
                            <input id="location" className={inputClass} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
                        </Field>
                        <Field label="Organizer" htmlFor="organizer_user_id" error={form.errors.organizer_user_id}>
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
                        <div className="sm:col-span-2 flex flex-wrap gap-4 text-sm">
                            <label className="inline-flex items-center gap-2">
                                <input type="radio" checked={scope === 'unit'} onChange={() => setScopeMode('unit')} />
                                Organizational unit
                            </label>
                            <label className="inline-flex items-center gap-2">
                                <input type="radio" checked={scope === 'project'} onChange={() => setScopeMode('project')} />
                                Project
                            </label>
                        </div>
                        {scope === 'unit' ? (
                            <Field label="Unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id}>
                                <select id="organizational_unit_id" className={inputClass} value={form.data.organizational_unit_id} onChange={(e) => form.setData('organizational_unit_id', e.target.value)}>
                                    <option value="">Choose</option>
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>{u.name}</option>
                                    ))}
                                </select>
                            </Field>
                        ) : (
                            <Field label="Project" htmlFor="project_id" error={form.errors.project_id}>
                                <select id="project_id" className={inputClass} value={form.data.project_id} onChange={(e) => form.setData('project_id', e.target.value)}>
                                    <option value="">Choose</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>{p.label}</option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </div>
                </FormSection>

                <FormSection title="Participants">
                    <div className="space-y-3">
                        {form.data.participants.map((p, index) => (
                            <div key={index} className="grid gap-3 sm:grid-cols-3">
                                <Field label="Person" htmlFor={`p_user_${index}`}>
                                    <SearchableSelect
                                        id={`p_user_${index}`}
                                        options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={p.user_id}
                                        onChange={(val) => updateParticipant(index, { user_id: val })}
                                        placeholder="Choose"
                                        searchPlaceholder="Search people…"
                                        clearable
                                    />
                                </Field>
                                <Field label="Role" htmlFor={`p_role_${index}`}>
                                    <select id={`p_role_${index}`} className={inputClass} value={p.role} onChange={(e) => updateParticipant(index, { role: e.target.value })}>
                                        {participant_roles.map((r) => (
                                            <option key={r} value={r}>{humanize(r)}</option>
                                        ))}
                                    </select>
                                </Field>
                                <div className="flex items-end">
                                    <button type="button" className={dangerButton} onClick={() => form.setData('participants', form.data.participants.filter((_, i) => i !== index))}>
                                        Remove
                                    </button>
                                </div>
                            </div>
                        ))}
                        <button type="button" className={linkButton} onClick={addParticipant}>
                            Add participant
                        </button>
                    </div>
                </FormSection>

                {creating && (
                    <FormSection title="Agenda (optional)">
                        <Field label="Agenda" htmlFor="agenda" error={form.errors.agenda}>
                            <textarea id="agenda" rows={4} className={inputClass} value={form.data.agenda} onChange={(e) => form.setData('agenda', e.target.value)} />
                        </Field>
                    </FormSection>
                )}
            </FormPage>
        </AccessShell>
    );
}
