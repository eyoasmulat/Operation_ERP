
import { Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

import AccessShell from '@/components/access/access-shell';
import { Badge, toIsoUtc } from '@/components/access/ui';
import {
    FormCard,
    FormRow,
    SideCard,
} from '@/components/attendance/record-form-parts';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import DateTimeField from '@/components/ui/date-time-field';
import {
    longDate,
    shortDate,
    shortDateTime,
} from '@/lib/attendance';

type Snapshot = {
    status: string;
    check_in_at: string | null;
    check_out_at: string | null;
    note: string | null;
    breaks?: {
        started_at: string;
        ended_at: string | null;
    }[];
};

type AttendanceStatus = {
    id: number;
    value: string;
    code: string;
    label: string;
    name: string;
    color?: string | null;
};

type FormProps = {
    record: {
        id: number;
        work_date: string;
        status: string;
        check_in_at: string | null;
        check_out_at: string | null;
        note: string | null;
        has_open_break?: boolean;
    } | null;

    breaks: {
        id: number;
        started_at: string;
        ended_at: string | null;
    }[];

    employee: {
        id: number;
        name: string;
        number: string;
    } | null;

    employees: {
        id: number;
        label: string;
    }[];

    preselected: number | null;
    today: string;
    statuses: AttendanceStatus[];

    adjustments: {
        id: number;
        action: string;
        by: string | null;
        reason: string;
        before: Snapshot | null;
        after: Snapshot;
        at: string | null;
    }[];
};

type FormData = {
    employee_profile_id: string;
    work_date: string;
    status: string;
    check_in_at: string;
    check_out_at: string;
    open_break_ended_at: string;
    note: string;
    reason: string;
};

function toLocalInput(value: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function safeToIsoUtc(value: string): string {
    if (value.trim() === '') {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        throw new Error('Please enter a valid date and time.');
    }

    return toIsoUtc(value);
}

const describe = (snapshot: Snapshot | null) =>
    snapshot === null
        ? 'nothing'
        : `${snapshot.status.replace('_', ' ')}, in ${
              snapshot.check_in_at === null
                  ? '-'
                  : new Date(snapshot.check_in_at).toLocaleString()
          }, out ${
              snapshot.check_out_at === null
                  ? '-'
                  : new Date(snapshot.check_out_at).toLocaleString()
          }${
              (snapshot.breaks ?? []).length > 0
                  ? `, ${(snapshot.breaks ?? []).length} break(s)${
                        (snapshot.breaks ?? []).some(
                            (b) => b.ended_at === null,
                        )
                            ? ' (one still open)'
                            : ''
                    }`
                  : ''
          }`;

export default function AttendanceForm() {
    const page = usePage<FormProps>().props;

    const record = page.record ?? null;
    const employee = page.employee ?? null;

    const employees = Array.isArray(page.employees)
        ? page.employees
        : [];

    const preselected = page.preselected ?? null;
    const today = page.today ?? '';

    const statuses = Array.isArray(page.statuses)
        ? page.statuses.filter(
              (item): item is AttendanceStatus =>
                  Boolean(
                      item &&
                          typeof item.value === 'string' &&
                          item.value.trim() !== '',
                  ),
          )
        : [];

    const adjustments = Array.isArray(page.adjustments)
        ? page.adjustments
        : [];

    const breaks = Array.isArray(page.breaks)
        ? page.breaks
        : [];

    const editing = record !== null && employee !== null;

    const defaultStatus =
        record?.status ?? statuses[0]?.value ?? '';

    const form = useForm<FormData>({
        employee_profile_id:
            preselected === null ? '' : String(preselected),

        work_date: record?.work_date ?? today,

        status: defaultStatus,

        check_in_at: toLocalInput(record?.check_in_at ?? null),

        check_out_at: toLocalInput(record?.check_out_at ?? null),

        open_break_ended_at: '',

        note: record?.note ?? '',

        reason: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        let payload: FormData;

        try {
            payload = {
                ...form.data,
                check_in_at: safeToIsoUtc(form.data.check_in_at),
                check_out_at: safeToIsoUtc(form.data.check_out_at),
                open_break_ended_at: safeToIsoUtc(
                    form.data.open_break_ended_at,
                ),
            };
        } catch (error) {
            form.setError(
                'check_in_at',
                error instanceof Error
                    ? error.message
                    : 'Please enter valid date and time values.',
            );
            return;
        }

        form.transform(() => payload);

        if (record === null) {
            form.post('/attendance/records', {
                preserveScroll: true,
            });
        } else {
            form.put(`/attendance/records/${record.id}`, {
                preserveScroll: true,
            });
        }
    }

    function updateField<K extends keyof FormData>(
        field: K,
        value: FormData[K],
    ) {
        form.clearErrors(field);
        form.setData((prev) => ({ ...prev, [field]: value }));
    }

    const rawErrors = form.errors as Record<string, string | undefined>;
    const generalError =
        rawErrors.access ||
        rawErrors.error ||
        rawErrors.message;

    return (
        <AccessShell
            title={
                editing
                    ? `Correct attendance: ${employee.name}`
                    : 'Add attendance record'
            }
            description={
                editing
                    ? `Record of ${longDate(record.work_date, true)}. You cannot change your own record.`
                    : 'Create a record for someone who could not clock in.'
            }
            breadcrumbs={[
                { label: 'HR' },
                { label: 'Attendance', href: '/attendance' },
                {
                    label: editing ? 'Correct record' : 'Add record',
                },
            ]}
        >
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
                <form onSubmit={submit} noValidate>
                    <FormCard
                        title="Record"
                        description="Every entry and correction is kept in the history with who made it and why."
                    >
                        <div className="grid gap-x-5 gap-y-5 sm:grid-cols-2">
                            {generalError && (
                                <div
                                    role="alert"
                                    aria-live="assertive"
                                    className="sm:col-span-2 rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive"
                                >
                                    {generalError}
                                </div>
                            )}

                            {editing ? (
                                <>
                                    <FormRow
                                        label="Employee"
                                        htmlFor="employee_name"
                                    >
                                        <Input
                                            id="employee_name"
                                            value={`${employee.name} (${employee.number})`}
                                            disabled
                                            readOnly
                                        />
                                    </FormRow>

                                    <FormRow
                                        label="Date"
                                        htmlFor="work_date_shown"
                                    >
                                        <Input
                                            id="work_date_shown"
                                            value={shortDate(
                                                record.work_date,
                                            )}
                                            disabled
                                            readOnly
                                        />
                                    </FormRow>
                                </>
                            ) : (
                                <>
                                    <FormRow
                                        label="Employee"
                                        htmlFor="employee_profile_id"
                                        error={
                                            form.errors.employee_profile_id
                                        }
                                        required
                                    >
                                        <Select
                                            value={
                                                form.data.employee_profile_id ||
                                                undefined
                                            }
                                            onValueChange={(value) =>
                                                updateField(
                                                    'employee_profile_id',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="employee_profile_id"
                                                aria-invalid={Boolean(
                                                    form.errors
                                                        .employee_profile_id,
                                                )}
                                            >
                                                <SelectValue placeholder="Choose an employee" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {employees.map((item) => (
                                                    <SelectItem
                                                        key={item.id}
                                                        value={String(
                                                            item.id,
                                                        )}
                                                    >
                                                        {item.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormRow>

                                    <FormRow
                                        label="Date"
                                        htmlFor="work_date"
                                        error={form.errors.work_date}
                                        hint="Today or earlier."
                                        required
                                    >
                                        <DateTimeField
                                            id="work_date"
                                            type="date"
                                            max={today}
                                            value={form.data.work_date}
                                            display={shortDate(
                                                form.data.work_date,
                                            )}
                                            onChange={(value) =>
                                                updateField(
                                                    'work_date',
                                                    value,
                                                )
                                            }
                                            invalid={Boolean(
                                                form.errors.work_date,
                                            )}
                                        />
                                    </FormRow>
                                </>
                            )}

                            <FormRow
                                label="Status"
                                htmlFor="status"
                                error={form.errors.status}
                                className="sm:col-span-2"
                                required
                            >
                                <Select
                                    value={
                                        form.data.status || undefined
                                    }
                                    onValueChange={(value) =>
                                        updateField('status', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="status"
                                        aria-invalid={Boolean(
                                            form.errors.status,
                                        )}
                                    >
                                        <SelectValue placeholder="Select attendance status" />
                                    </SelectTrigger>

                                    <SelectContent>
                                        {statuses.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.value}
                                            >
                                                {item.label ||
                                                    item.name ||
                                                    item.value}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormRow>

                            <FormRow
                                label="Check in"
                                htmlFor="check_in_at"
                                error={form.errors.check_in_at}
                            >
                                <DateTimeField
                                    id="check_in_at"
                                    type="datetime-local"
                                    value={form.data.check_in_at}
                                    display={shortDateTime(
                                        form.data.check_in_at,
                                    )}
                                    placeholder="Pick a time"
                                    onChange={(value) =>
                                        updateField(
                                            'check_in_at',
                                            value,
                                        )
                                    }
                                    invalid={Boolean(
                                        form.errors.check_in_at,
                                    )}
                                />
                            </FormRow>

                            <FormRow
                                label="Check out"
                                htmlFor="check_out_at"
                                error={form.errors.check_out_at}
                            >
                                <DateTimeField
                                    id="check_out_at"
                                    type="datetime-local"
                                    value={form.data.check_out_at}
                                    display={shortDateTime(
                                        form.data.check_out_at,
                                    )}
                                    placeholder="Pick a time"
                                    onChange={(value) =>
                                        updateField(
                                            'check_out_at',
                                            value,
                                        )
                                    }
                                    invalid={Boolean(
                                        form.errors.check_out_at,
                                    )}
                                />
                            </FormRow>

                            {record?.has_open_break && (
                                <FormRow
                                    label="Close the open break at"
                                    htmlFor="open_break_ended_at"
                                    error={
                                        form.errors.open_break_ended_at
                                    }
                                    hint="This break has no end time. Fill this in only if you know when it ended; the history keeps it as it was."
                                    className="sm:col-span-2"
                                >
                                    <DateTimeField
                                        id="open_break_ended_at"
                                        type="datetime-local"
                                        value={
                                            form.data.open_break_ended_at
                                        }
                                        display={shortDateTime(
                                            form.data.open_break_ended_at,
                                        )}
                                        placeholder="Pick a time"
                                        onChange={(value) =>
                                            updateField(
                                                'open_break_ended_at',
                                                value,
                                            )
                                        }
                                        invalid={Boolean(
                                            form.errors
                                                .open_break_ended_at,
                                        )}
                                    />
                                </FormRow>
                            )}

                            <FormRow
                                label="Note (optional)"
                                htmlFor="note"
                                error={form.errors.note}
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="note"
                                    placeholder="Anything worth remembering"
                                    value={form.data.note}
                                    onChange={(event) =>
                                        updateField(
                                            'note',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.note,
                                    )}
                                />
                            </FormRow>

                            <FormRow
                                label="Reason for this entry"
                                htmlFor="reason"
                                error={form.errors.reason}
                                hint="This reason is kept in the history."
                                className="sm:col-span-2"
                                required
                            >
                                <Input
                                    id="reason"
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        updateField(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.reason,
                                    )}
                                />
                            </FormRow>
                        </div>

                        <div className="mt-6 flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={
                                    form.processing ||
                                    statuses.length === 0
                                }
                            >
                                {form.processing
                                    ? 'Saving...'
                                    : editing
                                      ? 'Save correction'
                                      : 'Save record'}
                            </Button>

                            <Button
                                type="button"
                                variant="outline"
                                size="lg"
                                asChild
                            >
                                <Link href="/attendance">Cancel</Link>
                            </Button>
                        </div>

                        {statuses.length === 0 && (
                            <p className="mt-3 text-sm text-destructive">
                                No active attendance statuses are
                                configured. Add or activate statuses in
                                Attendance Statuses before creating a
                                record.
                            </p>
                        )}
                    </FormCard>
                </form>

                <div className="space-y-5">
                    <SideCard title="How it is stored">
                        <p>
                            Manual entries are marked as manual in the
                            records list. Later changes never overwrite
                            the original: each one is added to the history
                            of the record.
                        </p>
                    </SideCard>

                    {breaks.length > 0 && (
                        <SideCard title="Breaks recorded">
                            <ul className="space-y-1.5 text-foreground">
                                {breaks.map((item) => (
                                    <li key={item.id}>
                                        {new Date(
                                            item.started_at,
                                        ).toLocaleTimeString([], {
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        })}{' '}
                                        to{' '}
                                        {item.ended_at === null ? (
                                            <Badge tone="amber">
                                                no end recorded
                                            </Badge>
                                        ) : (
                                            new Date(
                                                item.ended_at,
                                            ).toLocaleTimeString([], {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                            })
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </SideCard>
                    )}

                    {adjustments.length > 0 && (
                        <SideCard title="History of this record">
                            <ol className="space-y-4">
                                {adjustments.map((item) => (
                                    <li
                                        key={item.id}
                                        className="border-l-2 border-border pl-3"
                                    >
                                        <p className="text-foreground">
                                            <Badge tone="indigo">
                                                {item.action}
                                            </Badge>{' '}
                                            by{' '}
                                            {item.by ??
                                                'someone who has since been removed'}
                                            {item.at !== null && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    &middot;{' '}
                                                    {new Date(
                                                        item.at,
                                                    ).toLocaleString()}
                                                </span>
                                            )}
                                        </p>

                                        <p className="mt-1">
                                            Reason: {item.reason}
                                        </p>

                                        <p className="mt-0.5 text-xs">
                                            {item.before !== null && (
                                                <>
                                                    Was:{' '}
                                                    {describe(
                                                        item.before,
                                                    )}
                                                    .{' '}
                                                </>
                                            )}
                                            Now: {describe(item.after)}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </SideCard>
                    )}
                </div>
            </div>
        </AccessShell>
    );
}