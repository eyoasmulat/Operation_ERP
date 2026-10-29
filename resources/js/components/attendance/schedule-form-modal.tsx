import { useForm } from '@inertiajs/react';
import { FormEvent, useEffect } from 'react';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { weekdays } from '@/lib/attendance';
import { cn } from '@/lib/utils';

export type ScheduleRow = {
    id: number;
    name: string;
    startTime: string;
    endTime: string;
    workingDays: number[];
    graceMinutes: string;
    timezone: string;
    breakMinutes: string;
    isDefault: boolean;
};

type FormData = { name: string; start_time: string; end_time: string; working_days: number[]; grace_minutes: string; timezone: string; break_minutes: string };

const blank = (timezone: string): FormData => ({ name: '', start_time: '', end_time: '', working_days: [1, 2, 3, 4, 5], grace_minutes: '', timezone, break_minutes: '0' });

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** null creates a schedule; a row edits (or finishes configuring) it. */
    editing: ScheduleRow | null;
    timezones: string[];
    defaultTimezone: string;
    onSaved: () => void;
};

/** Create or edit a work schedule in a dialog (design: "New schedule"). */
export default function ScheduleFormModal({ open, onOpenChange, editing, timezones, defaultTimezone, onSaved }: Props) {
    const form = useForm<FormData>(blank(defaultTimezone));
    const { setData, clearErrors } = form;

    useEffect(() => {
        if (!open) {
            return;
        }

        clearErrors();
        setData(
            editing === null
                ? blank(defaultTimezone)
                : {
                      name: editing.name,
                      start_time: editing.startTime,
                      end_time: editing.endTime,
                      working_days: editing.workingDays,
                      grace_minutes: editing.graceMinutes,
                      timezone: editing.timezone || defaultTimezone,
                      break_minutes: editing.breakMinutes,
                  },
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, editing?.id]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const done = {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onSaved();
            },
        };

        if (editing === null) {
            form.post('/attendance/schedules', done);
        } else {
            form.put(`/attendance/schedules/${editing.id}`, done);
        }
    }

    function toggleDay(day: number) {
        form.setData('working_days', form.data.working_days.includes(day) ? form.data.working_days.filter((d) => d !== day) : [...form.data.working_days, day].sort());
    }

    const error = (key: keyof FormData) =>
        form.errors[key] ? (
            <p role="alert" className="mt-1.5 text-sm text-destructive">
                {form.errors[key]}
            </p>
        ) : null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-[600px]">
                <DialogHeader className="px-7 pt-6 pb-4">
                    <DialogTitle>{editing === null ? 'New schedule' : `Edit ${editing.name}`}</DialogTitle>
                    <DialogDescription>
                        {editing?.isDefault
                            ? 'The default applies to everyone without their own schedule or a unit schedule. Fill in every field, save, then activate it.'
                            : 'Configure the hours, then activate it to use it.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className="grid flex-1 gap-x-5 gap-y-4 overflow-y-auto px-7 pb-6 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="ws_name">Name</Label>
                            <Input id="ws_name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} aria-invalid={Boolean(form.errors.name)} />
                            {error('name')}
                        </div>

                        <div>
                            <Label htmlFor="ws_timezone">Timezone</Label>
                            <Select value={form.data.timezone} onValueChange={(value) => form.setData('timezone', value)}>
                                <SelectTrigger id="ws_timezone" aria-invalid={Boolean(form.errors.timezone)}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {timezones.map((zone) => (
                                        <SelectItem key={zone} value={zone}>
                                            {zone}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {error('timezone')}
                        </div>

                        <div>
                            <Label htmlFor="ws_start">Start time</Label>
                            <Input id="ws_start" type="time" value={form.data.start_time} onChange={(event) => form.setData('start_time', event.target.value)} aria-invalid={Boolean(form.errors.start_time)} />
                            {error('start_time')}
                        </div>

                        <div>
                            <Label htmlFor="ws_end">End time</Label>
                            <Input id="ws_end" type="time" value={form.data.end_time} onChange={(event) => form.setData('end_time', event.target.value)} aria-invalid={Boolean(form.errors.end_time)} />
                            {error('end_time')}
                        </div>

                        <div>
                            <Label htmlFor="ws_grace">Grace period (minutes)</Label>
                            <Input id="ws_grace" type="number" min={0} max={240} value={form.data.grace_minutes} onChange={(event) => form.setData('grace_minutes', event.target.value)} aria-invalid={Boolean(form.errors.grace_minutes)} />
                            {error('grace_minutes')}
                        </div>

                        <div>
                            <Label htmlFor="ws_break">Scheduled break (minutes)</Label>
                            <Input id="ws_break" type="number" min={0} max={480} value={form.data.break_minutes} onChange={(event) => form.setData('break_minutes', event.target.value)} aria-invalid={Boolean(form.errors.break_minutes)} />
                            {error('break_minutes')}
                        </div>

                        <div className="sm:col-span-2">
                            <Label id="ws_days_label">Working days</Label>
                            <div role="group" aria-labelledby="ws_days_label" className="grid grid-cols-7 gap-2">
                                {weekdays.map((day) => {
                                    const selected = form.data.working_days.includes(day.value);

                                    return (
                                        <button
                                            key={day.value}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() => toggleDay(day.value)}
                                            className={cn(
                                                'h-11 rounded-lg border text-sm font-semibold transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
                                                selected ? 'border-primary bg-secondary text-primary' : 'border-input bg-card text-muted-foreground hover:bg-secondary/60',
                                            )}
                                        >
                                            {day.label}
                                        </button>
                                    );
                                })}
                            </div>
                            {error('working_days')}
                        </div>
                    </div>

                    <DialogFooter className="border-t border-border px-7 py-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving...' : editing === null ? 'Create schedule' : 'Save changes'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
