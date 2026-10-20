import { FormEvent, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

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
            form.transform(() => payload).post('/meetings');
        } else {
            form.transform(() => payload).put(`/meetings/${meeting.id}`);
        }
    }

    return (
        <AccessShell title={creating ? 'New meeting' : `Edit: ${meeting.title}`}>
            <Link href={creating ? '/meetings' : `/meetings/${meeting.id}`} className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back
            </Link>

            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Meeting">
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
                        <Field label="Starts at" htmlFor="starts_at" error={form.errors.starts_at}>
                            <input id="starts_at" type="datetime-local" className={inputClass} value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} />
                        </Field>
                        <Field label="Ends at" htmlFor="ends_at" error={form.errors.ends_at}>
                            <input id="ends_at" type="datetime-local" className={inputClass} value={form.data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} />
                        </Field>
                        <Field label="Location / link" htmlFor="location" error={form.errors.location}>
                            <input id="location" className={inputClass} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
                        </Field>
                        <Field label="Organizer" htmlFor="organizer_user_id" error={form.errors.organizer_user_id}>
                            <select id="organizer_user_id" className={inputClass} value={form.data.organizer_user_id} onChange={(e) => form.setData('organizer_user_id', e.target.value)}>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>{u.label}</option>
                                ))}
                            </select>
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
                </Card>

                <Card title="Participants">
                    <div className="space-y-3">
                        {form.data.participants.map((p, index) => (
                            <div key={index} className="grid gap-3 sm:grid-cols-3">
                                <Field label="Person" htmlFor={`p_user_${index}`}>
                                    <select id={`p_user_${index}`} className={inputClass} value={p.user_id} onChange={(e) => updateParticipant(index, { user_id: e.target.value })}>
                                        <option value="">Choose</option>
                                        {users.map((u) => (
                                            <option key={u.id} value={u.id}>{u.label}</option>
                                        ))}
                                    </select>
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
                </Card>

                {creating && (
                    <Card title="Agenda (optional)">
                        <Field label="Agenda" htmlFor="agenda" error={form.errors.agenda}>
                            <textarea id="agenda" rows={4} className={inputClass} value={form.data.agenda} onChange={(e) => form.setData('agenda', e.target.value)} />
                        </Field>
                    </Card>
                )}

                <button type="submit" className={primaryButton} disabled={form.processing}>
                    {creating ? 'Create meeting' : 'Save meeting'}
                </button>
            </form>
        </AccessShell>
    );
}
