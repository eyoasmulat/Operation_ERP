
import { useForm } from '@inertiajs/react';
import { FormEvent, useEffect } from 'react';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import DateTimeField from '@/components/ui/date-time-field';
import FormField from '@/components/ui/form-field';
import SegmentedControl from '@/components/ui/segmented-control';
import { shortDate } from '@/lib/attendance';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    schedules: { id: number; name: string }[];
    units: { id: number; name: string }[];
    employees: { id: number; label: string }[];
    today: string;
    onSaved: () => void;
};

type FormData = {
    schedule_id: string;
    target: string;
    employee_profile_id: string;
    organizational_unit_id: string;
    effective_from: string;
};

/** Assign an active schedule to one employee or a whole unit. */
export default function AssignScheduleModal({
    open,
    onOpenChange,
    schedules,
    units,
    employees,
    today,
    onSaved,
}: Props) {
    const form = useForm<FormData>({
        schedule_id: '',
        target: 'employee',
        employee_profile_id: '',
        organizational_unit_id: '',
        effective_from: today,
    });

    const { setData, clearErrors } = form;

    useEffect(() => {
        if (open) {
            clearErrors();

            setData({
                schedule_id: schedules.length === 1 ? String(schedules[0].id) : '',
                target: 'employee',
                employee_profile_id: '',
                organizational_unit_id: '',
                effective_from: today,
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post(`/attendance/schedules/${form.data.schedule_id}/assignments`, {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onSaved();
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-[500px]">
                <DialogHeader className="px-7 pt-6 pb-4">
                    <DialogTitle>Assign a schedule</DialogTitle>
                    <DialogDescription>
                        An employee&rsquo;s own assignment wins over their unit&rsquo;s.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className="flex-1 space-y-4 overflow-y-auto px-7 pb-6">
                        <FormField
                            label="Schedule"
                            htmlFor="as_schedule"
                            required
                            error={form.errors.schedule_id}
                        >
                            <Select
                                value={form.data.schedule_id || undefined}
                                onValueChange={(value) => form.setData('schedule_id', value)}
                            >
                                <SelectTrigger
                                    id="as_schedule"
                                    aria-invalid={Boolean(form.errors.schedule_id)}
                                >
                                    <SelectValue placeholder="Choose a schedule" />
                                </SelectTrigger>

                                <SelectContent>
                                    {schedules.map((item) => (
                                        <SelectItem key={item.id} value={String(item.id)}>
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            {schedules.length === 0 && (
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    Only active schedules can be assigned. Activate one first.
                                </p>
                            )}
                        </FormField>

                        <FormField
                            label="Assign to"
                            htmlFor="as_target_label"
                            required
                            error={form.errors.target}
                        >
                            <SegmentedControl
                                label="Assign to"
                                value={form.data.target}
                                onChange={(value) => form.setData('target', value)}
                                options={[
                                    { value: 'employee', label: 'Employee' },
                                    { value: 'unit', label: 'Unit' },
                                ]}
                            />
                        </FormField>

                        {form.data.target === 'employee' ? (
                            <FormField
                                label="Employee"
                                htmlFor="as_employee"
                                required
                                error={form.errors.employee_profile_id}
                            >
                                <Select
                                    value={form.data.employee_profile_id || undefined}
                                    onValueChange={(value) =>
                                        form.setData('employee_profile_id', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="as_employee"
                                        aria-invalid={Boolean(form.errors.employee_profile_id)}
                                    >
                                        <SelectValue placeholder="Choose an employee" />
                                    </SelectTrigger>

                                    <SelectContent>
                                        {employees.map((item) => (
                                            <SelectItem key={item.id} value={String(item.id)}>
                                                {item.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        ) : (
                            <FormField
                                label="Unit"
                                htmlFor="as_unit"
                                required
                                error={form.errors.organizational_unit_id}
                            >
                                <Select
                                    value={form.data.organizational_unit_id || undefined}
                                    onValueChange={(value) =>
                                        form.setData('organizational_unit_id', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="as_unit"
                                        aria-invalid={Boolean(form.errors.organizational_unit_id)}
                                    >
                                        <SelectValue placeholder="Choose a unit" />
                                    </SelectTrigger>

                                    <SelectContent>
                                        {units.map((item) => (
                                            <SelectItem key={item.id} value={String(item.id)}>
                                                {item.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        )}

                        <FormField
                            label="Effective from"
                            htmlFor="as_from"
                            required
                            error={form.errors.effective_from}
                        >
                            <DateTimeField
                                id="as_from"
                                type="date"
                                value={form.data.effective_from}
                                display={shortDate(form.data.effective_from)}
                                onChange={(value) => form.setData('effective_from', value)}
                                invalid={Boolean(form.errors.effective_from)}
                            />
                        </FormField>
                    </div>

                    <DialogFooter className="border-t border-border px-7 py-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>

                        <Button
                            type="submit"
                            disabled={form.processing || form.data.schedule_id === ''}
                        >
                            {form.processing ? 'Assigning...' : 'Assign'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
