import { FormEvent, useMemo } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Loader2, X } from 'lucide-react';
import MiniCalendar from '@/components/common/mini-calendar';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import { useInertiaProps } from '@/hooks/use-inertia-props';
import { humanize } from '@/lib/projects';
import { cn } from '@/lib/utils';

type FormProps = {
    defaults: {
        project_id: number | null;
        organizational_unit_id: number | null;
        organizer_user_id: number;
        starts_at: string; // YYYY-MM-DDTHH:mm
        ends_at: string;
    };
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    users: { id: number; label: string }[];
    participant_roles: string[];
};

type Participant = { user_id: string; role: string };

const NONE = '__none__';

/** Half-hour choices, plus the default time if it is not on the half-hour grid. */
function timeOptions(extra: string[]): string[] {
    const list = new Set<string>(extra);

    for (let minutes = 6 * 60; minutes <= 21 * 60 + 30; minutes += 30) {
        list.add(`${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`);
    }

    return [...list].sort();
}

/**
 * Schedule a meeting: pick the day on a calendar, then the time, people and place.
 * It loads the same data as the full /meetings/create form and posts to the same route.
 */
export default function MeetingScheduleModal({ open, onOpenChange, initialDate }: { open: boolean; onOpenChange: (open: boolean) => void; initialDate?: string | null }) {
    const { props, failed } = useInertiaProps<FormProps>('/meetings/create', open);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-4xl">
                <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                    <DialogTitle>Schedule a meeting</DialogTitle>
                    <DialogDescription>Pick a day on the calendar, then a time. Participants are notified by the system when the meeting is created.</DialogDescription>
                </DialogHeader>

                {props ? (
                    <ScheduleBody key={initialDate ?? 'default'} props={props} initialDate={initialDate ?? null} onCancel={() => onOpenChange(false)} />
                ) : failed ? (
                    <div className="space-y-3 px-7 py-10 text-sm">
                        <p className="text-muted-foreground">The form could not be loaded. Refresh the page and try again, or open the full form.</p>
                        <Link href="/meetings/create" className="font-semibold text-primary hover:underline">
                            Open the full form
                        </Link>
                    </div>
                ) : (
                    <div className="flex items-center justify-center gap-2 px-7 py-16 text-sm text-muted-foreground" role="status">
                        <Loader2 className="size-4 animate-spin" /> Loading form...
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

function ScheduleBody({ props, initialDate, onCancel }: { props: FormProps; initialDate: string | null; onCancel: () => void }) {
    const { defaults, units, projects, users, participant_roles } = props;
    const defaultRole = participant_roles.includes('required') ? 'required' : (participant_roles[0] ?? 'required');
    const startDefault = defaults.starts_at.slice(11, 16);
    const endDefault = defaults.ends_at.slice(11, 16);
    const times = useMemo(() => timeOptions([startDefault, endDefault]), [startDefault, endDefault]);

    const form = useForm({
        title: '',
        date: initialDate ?? defaults.starts_at.slice(0, 10),
        start_time: startDefault,
        end_time: endDefault,
        location: '',
        scope: defaults.project_id ? 'project' : 'unit',
        organizational_unit_id: defaults.organizational_unit_id ? String(defaults.organizational_unit_id) : '',
        project_id: defaults.project_id ? String(defaults.project_id) : '',
        organizer_user_id: String(defaults.organizer_user_id),
        agenda: '',
        participants: [] as Participant[],
    });

    const userName = (id: string) => users.find((user) => String(user.id) === id)?.label ?? id;
    const endsBeforeStart = form.data.end_time <= form.data.start_time;
    const err = (message?: string) =>
        message ? (
            <p role="alert" className="mt-1.5 text-sm text-destructive">
                {message}
            </p>
        ) : null;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (endsBeforeStart) {
            return;
        }

        form.transform((data) => ({
            title: data.title,
            starts_at: `${data.date}T${data.start_time}`,
            ends_at: `${data.date}T${data.end_time}`,
            location: data.location,
            organizational_unit_id: data.scope === 'unit' ? data.organizational_unit_id : '',
            project_id: data.scope === 'project' ? data.project_id : '',
            organizer_user_id: data.organizer_user_id,
            agenda: data.agenda,
            participants: data.participants,
        }));
        form.post('/meetings'); // the server then opens the new meeting
    }

    const timeSelect = (id: string, key: 'start_time' | 'end_time') => (
        <Select value={form.data[key]} onValueChange={(value) => form.setData(key, value)}>
            <SelectTrigger id={id} size="sm">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {times.map((time) => (
                    <SelectItem key={time} value={time}>
                        {time}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
            <div className="grid flex-1 overflow-y-auto md:grid-cols-2">
                <div className="space-y-5 border-border px-7 py-6 md:border-r">
                    <div>
                        <Label htmlFor="mt_title">Title</Label>
                        <Input id="mt_title" autoFocus value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} aria-invalid={Boolean(form.errors.title)} />
                        {err(form.errors.title)}
                    </div>

                    <div>
                        <Label htmlFor="mt_location">Location or video link</Label>
                        <Input id="mt_location" value={form.data.location} onChange={(event) => form.setData('location', event.target.value)} placeholder="Meeting room 2, or https://..." />
                        {err(form.errors.location)}
                    </div>

                    <div>
                        <Label>This meeting belongs to</Label>
                        <div className="mb-3 inline-flex rounded-lg border border-input bg-card p-0.5 text-sm font-semibold">
                            {(['unit', 'project'] as const).map((scope) => (
                                <button
                                    key={scope}
                                    type="button"
                                    onClick={() => form.setData('scope', scope)}
                                    aria-pressed={form.data.scope === scope}
                                    className={cn('rounded-md px-3.5 py-1.5 transition-colors', form.data.scope === scope ? 'bg-secondary text-primary' : 'text-muted-foreground hover:text-foreground')}
                                >
                                    {scope === 'unit' ? 'A unit' : 'A project'}
                                </button>
                            ))}
                        </div>
                        {form.data.scope === 'unit' ? (
                            <>
                                <Select value={form.data.organizational_unit_id || undefined} onValueChange={(value) => form.setData('organizational_unit_id', value)}>
                                    <SelectTrigger aria-label="Unit" aria-invalid={Boolean(form.errors.organizational_unit_id)}>
                                        <SelectValue placeholder="Choose a unit" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((unit) => (
                                            <SelectItem key={unit.id} value={String(unit.id)}>
                                                {unit.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {err(form.errors.organizational_unit_id)}
                            </>
                        ) : (
                            <>
                                <Select value={form.data.project_id || undefined} onValueChange={(value) => form.setData('project_id', value)}>
                                    <SelectTrigger aria-label="Project" aria-invalid={Boolean(form.errors.project_id)}>
                                        <SelectValue placeholder="Choose a project" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {projects.map((project) => (
                                            <SelectItem key={project.id} value={String(project.id)}>
                                                {project.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {err(form.errors.project_id)}
                            </>
                        )}
                    </div>

                    <div>
                        <Label htmlFor="mt_organizer">Organizer</Label>
                        <Select value={form.data.organizer_user_id} onValueChange={(value) => form.setData('organizer_user_id', value)}>
                            <SelectTrigger id="mt_organizer">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {users.map((user) => (
                                    <SelectItem key={user.id} value={String(user.id)}>
                                        {user.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {err(form.errors.organizer_user_id)}
                    </div>

                    <div>
                        <Label htmlFor="mt_agenda">Agenda (optional)</Label>
                        <Textarea id="mt_agenda" rows={3} value={form.data.agenda} onChange={(event) => form.setData('agenda', event.target.value)} />
                        {err(form.errors.agenda)}
                    </div>
                </div>

                <div className="space-y-5 px-7 py-6">
                    <MiniCalendar value={form.data.date} onChange={(date) => form.setData('date', date)} />

                    <div>
                        <p className="mb-2 text-sm font-semibold">
                            {new Date(`${form.data.date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })}
                        </p>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label htmlFor="mt_start">From</Label>
                                {timeSelect('mt_start', 'start_time')}
                            </div>
                            <div>
                                <Label htmlFor="mt_end">To</Label>
                                {timeSelect('mt_end', 'end_time')}
                            </div>
                        </div>
                        {endsBeforeStart && (
                            <p role="alert" className="mt-1.5 text-sm text-destructive">
                                The meeting must end after it starts.
                            </p>
                        )}
                        {err(form.errors.starts_at ?? form.errors.ends_at)}
                    </div>

                    <div>
                        <Label>Participants</Label>
                        <Select
                            value=""
                            onValueChange={(value) => form.setData('participants', [...form.data.participants, { user_id: value, role: defaultRole }])}
                        >
                            <SelectTrigger size="sm" aria-label="Add a participant">
                                <SelectValue placeholder="Add a person" />
                            </SelectTrigger>
                            <SelectContent>
                                {users
                                    .filter((user) => !form.data.participants.some((p) => p.user_id === String(user.id)))
                                    .map((user) => (
                                        <SelectItem key={user.id} value={String(user.id)}>
                                            {user.label}
                                        </SelectItem>
                                    ))}
                            </SelectContent>
                        </Select>

                        {form.data.participants.length > 0 && (
                            <ul className="mt-3 space-y-2">
                                {form.data.participants.map((participant, index) => (
                                    <li key={participant.user_id} className="flex items-center gap-2 rounded-lg border border-border px-3 py-1.5">
                                        <span className="flex-1 truncate text-sm font-semibold">{userName(participant.user_id)}</span>
                                        <Select
                                            value={participant.role}
                                            onValueChange={(value) => form.setData('participants', form.data.participants.map((p, i) => (i === index ? { ...p, role: value } : p)))}
                                        >
                                            <SelectTrigger size="sm" aria-label={`Role of ${userName(participant.user_id)}`} className="h-8 w-auto min-w-28 text-xs">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {participant_roles.map((role) => (
                                                    <SelectItem key={role} value={role}>
                                                        {humanize(role)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-7 text-muted-foreground"
                                            aria-label={`Remove ${userName(participant.user_id)}`}
                                            onClick={() => form.setData('participants', form.data.participants.filter((_, i) => i !== index))}
                                        >
                                            <X />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {err(form.errors.participants)}
                    </div>
                </div>
            </div>

            <DialogFooter className="border-t border-border px-7 py-4">
                <Button type="button" variant="outline" onClick={onCancel}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing || endsBeforeStart}>
                    {form.processing ? 'Scheduling...' : 'Schedule meeting'}
                </Button>
            </DialogFooter>
        </form>
    );
}
