
import { FormEvent, useEffect } from 'react';
import { useForm } from '@inertiajs/react';

import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import { Switch } from '@/components/shadcn/switch';
import FormField from '@/components/ui/form-field';

export type LeaveTypeRow = {
    id: number;
    name: string;
    code: string;
    description: string;
    annualDays: string;
    dayCounting: string;
    isPaid: boolean;
    requiresApproval: boolean;
    allowsHalfDay: boolean;
    requiresDocument: boolean;
};

type FormData = {
    name: string;
    code: string;
    description: string;
    annual_days: string;
    is_paid: boolean;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
};

const blank: FormData = {
    name: '',
    code: '',
    description: '',
    annual_days: '',
    is_paid: true,
    requires_approval: true,
    allows_half_day: true,
    day_counting: 'working_days',
    requires_document: false,
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    editing: LeaveTypeRow | null;
    onSaved: () => void;
};

const TOGGLES: {
    key: 'requires_approval' | 'allows_half_day' | 'requires_document';
    title: string;
    hint: string;
}[] = [
    {
        key: 'requires_approval',
        title: 'Needs approval',
        hint: 'A manager must approve each request.',
    },
    {
        key: 'allows_half_day',
        title: 'Can be taken as a half day',
        hint: 'Shows a half-day option on the request form.',
    },
    {
        key: 'requires_document',
        title: 'Requires supporting document',
        hint: 'The request cannot be submitted without a file.',
    },
];

export default function LeaveTypeFormModal({
    open,
    onOpenChange,
    editing,
    onSaved,
}: Props) {
    const form = useForm<FormData>(blank);
    const { clearErrors } = form;

    useEffect(() => {
        if (!open) {
            return;
        }

        clearErrors();

        form.setData(
            editing === null
                ? blank
                : {
                      name: editing.name,
                      code: editing.code,
                      description: editing.description,
                      annual_days: editing.annualDays,
                      is_paid: editing.isPaid,
                      requires_approval: editing.requiresApproval,
                      allows_half_day: editing.allowsHalfDay,
                      day_counting: editing.dayCounting,
                      requires_document: editing.requiresDocument,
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
            form.post('/leave/types', done);
        } else {
            form.put(`/leave/types/${editing.id}`, done);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-[640px]">
                <DialogHeader className="px-7 pt-6 pb-4">
                    <DialogTitle>
                        {editing === null
                            ? 'New leave type'
                            : `Edit ${editing.name}`}
                    </DialogTitle>

                    <DialogDescription>
                        Leave the allowance empty for a type with no yearly
                        limit. Unpaid leave can be deducted from payroll.
                    </DialogDescription>
                </DialogHeader>

                <form
                    onSubmit={submit}
                    noValidate
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="grid flex-1 gap-x-5 gap-y-4 overflow-y-auto px-7 pb-6 sm:grid-cols-2">
                        <FormField
                            label="Name"
                            htmlFor="lt_name"
                            required
                            error={form.errors.name}
                        >
                            <Input
                                id="lt_name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.name)}
                                required
                            />
                        </FormField>

                        <FormField
                            label="Code"
                            htmlFor="lt_code"
                            required
                            error={form.errors.code}
                        >
                            <Input
                                id="lt_code"
                                value={form.data.code}
                                onChange={(event) =>
                                    form.setData('code', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.code)}
                                required
                            />

                            {!form.errors.code && (
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    Letters, digits, dash and underscore.
                                </p>
                            )}
                        </FormField>

                        <FormField
                            label="Payment"
                            htmlFor="lt_payment"
                            error={form.errors.is_paid}
                        >
                            <Select
                                value={form.data.is_paid ? 'paid' : 'unpaid'}
                                onValueChange={(value) =>
                                    form.setData('is_paid', value === 'paid')
                                }
                            >
                                <SelectTrigger
                                    id="lt_payment"
                                    aria-invalid={Boolean(form.errors.is_paid)}
                                >
                                    <SelectValue />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="paid">
                                        Paid leave
                                    </SelectItem>
                                    <SelectItem value="unpaid">
                                        Unpaid leave
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            {!form.errors.is_paid && (
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    Unpaid leave is eligible for payroll
                                    deduction when approved.
                                </p>
                            )}
                        </FormField>

                        <FormField
                            label="Days per year"
                            htmlFor="lt_days"
                            error={form.errors.annual_days}
                        >
                            <Input
                                id="lt_days"
                                type="number"
                                min={0}
                                max={366}
                                step={0.5}
                                value={form.data.annual_days}
                                onChange={(event) =>
                                    form.setData(
                                        'annual_days',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(form.errors.annual_days)}
                            />
                        </FormField>

                        <FormField
                            label="Day counting"
                            htmlFor="lt_counting"
                            error={form.errors.day_counting}
                        >
                            <Select
                                value={form.data.day_counting}
                                onValueChange={(value) =>
                                    form.setData('day_counting', value)
                                }
                            >
                                <SelectTrigger
                                    id="lt_counting"
                                    aria-invalid={Boolean(
                                        form.errors.day_counting,
                                    )}
                                >
                                    <SelectValue />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="working_days">
                                        Working days
                                    </SelectItem>
                                    <SelectItem value="calendar_days">
                                        Calendar days
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>

                        <div className="sm:col-span-2">
                            <FormField
                                label="Description"
                                htmlFor="lt_description"
                                error={form.errors.description}
                            >
                                <Input
                                    id="lt_description"
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.description,
                                    )}
                                />
                            </FormField>
                        </div>

                        <div className="space-y-3 sm:col-span-2">
                            {TOGGLES.map((toggle) => (
                                <div
                                    key={toggle.key}
                                    className="flex items-center justify-between gap-4 rounded-xl border border-border px-4 py-3"
                                >
                                    <div>
                                        <Label
                                            htmlFor={`lt_${toggle.key}`}
                                            className="mb-0 cursor-pointer text-[15px] font-bold"
                                        >
                                            {toggle.title}
                                        </Label>

                                        <p className="text-sm text-muted-foreground">
                                            {toggle.hint}
                                        </p>
                                    </div>

                                    <Switch
                                        id={`lt_${toggle.key}`}
                                        checked={form.data[toggle.key]}
                                        onCheckedChange={(checked) =>
                                            form.setData(toggle.key, checked)
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                    </div>

                    <DialogFooter className="border-t border-border px-7 py-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>

                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Saving...'
                                : editing === null
                                  ? 'Create type'
                                  : 'Save changes'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
