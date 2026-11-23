
import { FormEvent, useMemo, useRef, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { CalendarDays, Info, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { initialsOf } from '@/components/common/detail-header';
import BalanceBar from '@/components/hr/balance-bar';
import { Button } from '@/components/shadcn/button';
import { Label } from '@/components/shadcn/label';
import { Switch } from '@/components/shadcn/switch';
import { Textarea } from '@/components/shadcn/textarea';
import ValidationSummary from '@/components/ui/validation-summary';
import { cn } from '@/lib/utils';

type LeaveType = {
    id: number;
    name: string;
    code?: string;
    annual_days: number | null;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
};

type Balance = {
    leave_type_id: number;
    entitlement?: number | null;
    used?: number;
    pending?: number;
    remaining: number | null;
};

type CreateProps = {
    employee: {
        id: number;
        name: string;
        number: string | null;
        unit: string | null;
    } | null;
    approver: string | null;
    holidays: string[];
    working_days: number[];
    types: LeaveType[];
    balances: Balance[];
    year: number;
    today: string;
    earliest_start: string;
    attachment_max_kb: number;
};

type FormData = {
    leave_type_id: string;
    start_date: string;
    end_date: string;
    is_half_day: boolean;
    reason: string;
    attachment: File | null;
};

const ALLOWED_FILE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

const parse = (date: string) => new Date(`${date}T00:00:00`);

const fmt = (date: string, options: Intl.DateTimeFormatOptions) =>
    parse(date).toLocaleDateString('en-GB', options);

const dayText = (value: number) =>
    Number.isInteger(value) ? String(value) : value.toFixed(1);

const badgeOf = (type: LeaveType) =>
    (type.code ?? type.name.replace(/[^A-Za-z]/g, ''))
        .slice(0, 2)
        .toUpperCase();

function DateField({
    id,
    value,
    onChange,
    min,
    disabled,
    invalid,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    min?: string;
    disabled?: boolean;
    invalid?: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <div
            className={cn(
                'relative rounded-lg transition',
                disabled && 'opacity-60',
                'has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/30',
            )}
        >
            <div
                aria-hidden
                className={cn(
                    'pointer-events-none flex h-12 w-full items-center justify-between rounded-lg border bg-card px-4 text-left text-[15px]',
                    invalid ? 'border-destructive' : 'border-input',
                    !value && 'text-muted-foreground',
                )}
            >
                {value
                    ? fmt(value, {
                          weekday: 'short',
                          day: 'numeric',
                          month: 'short',
                          year: 'numeric',
                      })
                    : 'Choose a date'}

                <CalendarDays className="size-4 text-foreground" />
            </div>

            <input
                ref={input}
                id={id}
                type="date"
                min={min}
                value={value}
                disabled={disabled}
                aria-invalid={invalid}
                onChange={(event) => onChange(event.target.value)}
                onClick={() => input.current?.showPicker?.()}
                className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
            />
        </div>
    );
}

export default function LeaveCreate() {
    const {
        employee,
        approver,
        holidays,
        working_days,
        types,
        balances,
        year,
        earliest_start,
        attachment_max_kb,
    } = usePage<CreateProps>().props;

    const form = useForm<FormData>({
        leave_type_id: '',
        start_date: '',
        end_date: '',
        is_half_day: false,
        reason: '',
        attachment: null,
    });

    const [dragging, setDragging] = useState(false);
    const [attachmentError, setAttachmentError] = useState<string | null>(null);

    const fileInput = useRef<HTMLInputElement>(null);

    const selected = types.find(
        (type) => String(type.id) === form.data.leave_type_id,
    );

    const balance = balances.find(
        (item) => String(item.leave_type_id) === form.data.leave_type_id,
    );

    const calendarCounting = selected?.day_counting === 'calendar_days';

    const duration = useMemo(() => {
        const {
            start_date: start,
            end_date: end,
            is_half_day: half,
        } = form.data;

        if (!selected || start === '' || end === '' || end < start) {
            return null;
        }

        if (half) {
            return 0.5;
        }

        const skipped = new Set(holidays);
        let count = 0;

        for (
            let day = parse(start);
            day <= parse(end) && count < 400;
            day = new Date(
                day.getFullYear(),
                day.getMonth(),
                day.getDate() + 1,
            )
        ) {
            const weekday = day.getDay() === 0 ? 7 : day.getDay();

            const key = [
                day.getFullYear(),
                String(day.getMonth() + 1).padStart(2, '0'),
                String(day.getDate()).padStart(2, '0'),
            ].join('-');

            if (
                calendarCounting ||
                (working_days.includes(weekday) && !skipped.has(key))
            ) {
                count++;
            }
        }

        return count;
    }, [form.data, selected, calendarCounting, holidays, working_days]);

    function validateAttachment(file: File | null): boolean {
        setAttachmentError(null);

        if (!file) {
            if (selected?.requires_document) {
                setAttachmentError(
                    'A supporting document is required for this leave type.',
                );
                return false;
            }

            return true;
        }

        const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

        if (!ALLOWED_FILE_EXTENSIONS.includes(extension)) {
            setAttachmentError(
                'Please upload a PDF, JPG, JPEG, PNG, or WEBP file.',
            );
            return false;
        }

        if (file.size > attachment_max_kb * 1024) {
            setAttachmentError(
                `The file must not exceed ${attachment_max_kb} KB.`,
            );
            return false;
        }

        return true;
    }

    function chooseAttachment(file: File | null) {
        if (!validateAttachment(file)) {
            form.setData('attachment', null);

            if (fileInput.current) {
                fileInput.current.value = '';
            }

            return;
        }

        form.setData('attachment', file);
    }

    function removeAttachment() {
        form.setData('attachment', null);
        setAttachmentError(null);

        if (fileInput.current) {
            fileInput.current.value = '';
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!selected) {
            return;
        }

        if (!form.data.start_date || !form.data.end_date) {
            return;
        }

        if (form.data.end_date < form.data.start_date) {
            return;
        }

        if (!validateAttachment(form.data.attachment)) {
            return;
        }

        form.post('/leave', {
            forceFormData: true,
            preserveScroll: true,
            onError: () => {
                // Laravel validation errors are displayed by ValidationSummary
                // and the individual field error messages.
            },
        });
    }

    function changeStart(value: string) {
        form.setData((data) => ({
            ...data,
            start_date: value,
            end_date:
                data.end_date === '' ||
                data.end_date < value ||
                data.is_half_day
                    ? value
                    : data.end_date,
        }));
    }

    function toggleHalfDay(checked: boolean) {
        form.setData((data) => ({
            ...data,
            is_half_day: checked,
            end_date: checked ? data.start_date : data.end_date,
        }));
    }

    function pickType(type: LeaveType) {
        form.setData((data) => ({
            ...data,
            leave_type_id: String(type.id),
            is_half_day: type.allows_half_day ? data.is_half_day : false,
        }));

        setAttachmentError(null);
    }

    const remaining = balance?.remaining ?? null;

    const after =
        remaining !== null && duration !== null
            ? remaining - duration
            : null;

    const total = selected?.annual_days ?? null;

    const alreadyTaken =
        total !== null && remaining !== null ? total - remaining : 0;

    const breadcrumbs = [
        { label: 'HR' },
        { label: 'Leave', href: '/leave' },
        { label: 'Request leave' },
    ];

    if (employee === null) {
        return (
            <AccessShell
                title="Request leave"
                description="Pick a type, choose your dates and send it for approval."
                breadcrumbs={breadcrumbs}
            >
                <div className="flex items-start gap-3 rounded-2xl bg-brand-amber-soft p-5 text-brand-amber-ink">
                    <Info className="mt-0.5 size-5 shrink-0" />

                    <div>
                        <p className="font-bold">Employee record not linked</p>

                        <p className="mt-1 text-sm">
                            Your login is not linked to an active employee
                            record, so leave cannot be requested. Ask HR to link
                            it.
                        </p>
                    </div>
                </div>
            </AccessShell>
        );
    }

    const section =
        'rounded-2xl border border-border bg-card p-6 shadow-xs';

    const attachmentRequired =
        selected?.requires_document === true;

    const canSubmit =
        selected !== undefined &&
        form.data.start_date !== '' &&
        form.data.end_date !== '' &&
        form.data.end_date >= form.data.start_date &&
        (!attachmentRequired || form.data.attachment !== null) &&
        !form.processing;

    return (
        <AccessShell
            title="Request leave"
            description="Pick a type, choose your dates and send it for approval."
            breadcrumbs={breadcrumbs}
        >
            <form
                onSubmit={submit}
                noValidate
                className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]"
            >
                <div className="space-y-5">
                    <ValidationSummary errors={form.errors} />

                    <section className={section} aria-labelledby="step-type">
                        <h2
                            id="step-type"
                            className="text-lg font-bold tracking-tight"
                        >
                            1 · Leave type
                            <span className="text-destructive" aria-hidden="true"> *</span>
                        </h2>

                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Balances are for {year}.
                        </p>

                        {types.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No leave types are available yet. Ask HR to set
                                them up.
                            </p>
                        ) : (
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {types.map((type) => {
                                    const isSelected =
                                        String(type.id) ===
                                        form.data.leave_type_id;

                                    const typeBalance = balances.find(
                                        (item) =>
                                            item.leave_type_id === type.id,
                                    );

                                    const limited =
                                        type.annual_days !== null &&
                                        typeBalance?.remaining !== null &&
                                        typeBalance?.remaining !== undefined;

                                    return (
                                        <button
                                            key={type.id}
                                            type="button"
                                            aria-pressed={isSelected}
                                            onClick={() => pickType(type)}
                                            className={cn(
                                                'rounded-xl border-2 p-4 text-left transition focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                                                isSelected
                                                    ? 'border-primary bg-secondary/40'
                                                    : 'border-border bg-card hover:border-primary/40',
                                            )}
                                        >
                                            <span className="flex items-start justify-between gap-2">
                                                <span className="min-w-0 truncate text-[15px] font-bold">
                                                    {type.name}
                                                </span>

                                                <span
                                                    className={cn(
                                                        'grid h-6 min-w-8 shrink-0 place-items-center rounded-md px-1.5 text-[11px] font-bold text-white',
                                                        isSelected
                                                            ? 'bg-primary'
                                                            : 'bg-primary/40',
                                                    )}
                                                >
                                                    {badgeOf(type)}
                                                </span>
                                            </span>

                                            <span className="mt-3 block text-2xl font-bold tracking-tight">
                                                {limited
                                                    ? `${dayText(typeBalance!.remaining!)} days`
                                                    : 'No limit'}
                                            </span>

                                            <span className="mt-0.5 block text-sm text-muted-foreground">
                                                {limited
                                                    ? `of ${dayText(type.annual_days!)} left`
                                                    : type.day_counting ===
                                                        'calendar_days'
                                                      ? 'calendar days'
                                                      : 'working days'}

                                                {type.requires_document &&
                                                    ' · document'}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </section>

                    <section className={section} aria-labelledby="step-dates">
                        <h2
                            id="step-dates"
                            className="text-lg font-bold tracking-tight"
                        >
                            2 · Dates
                        </h2>

                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="start_date">
                                    Start date
                                    <span className="text-destructive" aria-hidden="true"> *</span>
                                </Label>

                                <DateField
                                    id="start_date"
                                    min={earliest_start}
                                    value={form.data.start_date}
                                    onChange={changeStart}
                                    invalid={Boolean(form.errors.start_date)}
                                />

                                {form.errors.start_date && (
                                    <p
                                        role="alert"
                                        className="mt-1.5 text-sm text-destructive"
                                    >
                                        {form.errors.start_date}
                                    </p>
                                )}
                            </div>

                            <div>
                                <Label htmlFor="end_date">
                                    End date
                                    <span className="text-destructive" aria-hidden="true"> *</span>
                                </Label>

                                <DateField
                                    id="end_date"
                                    min={
                                        form.data.start_date || earliest_start
                                    }
                                    value={form.data.end_date}
                                    onChange={(value) =>
                                        form.setData('end_date', value)
                                    }
                                    disabled={form.data.is_half_day}
                                    invalid={Boolean(form.errors.end_date)}
                                />

                                {form.errors.end_date && (
                                    <p
                                        role="alert"
                                        className="mt-1.5 text-sm text-destructive"
                                    >
                                        {form.errors.end_date}
                                    </p>
                                )}
                            </div>
                        </div>

                        {selected?.allows_half_day && (
                            <div className="mt-4 flex items-center justify-between gap-4 rounded-xl border border-border px-4 py-3">
                                <div>
                                    <Label
                                        htmlFor="is_half_day"
                                        className="mb-0 cursor-pointer text-[15px] font-bold"
                                    >
                                        Half day
                                    </Label>

                                    <p className="text-sm text-muted-foreground">
                                        {selected.name} can be taken as a half
                                        day.
                                    </p>
                                </div>

                                <Switch
                                    id="is_half_day"
                                    checked={form.data.is_half_day}
                                    disabled={!form.data.start_date}
                                    onCheckedChange={toggleHalfDay}
                                />
                            </div>
                        )}

                        <p
                            className="mt-4 rounded-xl bg-secondary px-4 py-3.5 text-[15px] font-semibold text-secondary-foreground"
                            role="status"
                        >
                            {!selected
                                ? 'Choose a leave type, then your dates, to see how many days this takes.'
                                : duration === null
                                  ? 'Choose your dates to see how many days this takes.'
                                  : form.data.is_half_day
                                    ? 'Half day · counts as 0.5 of a day'
                                    : `${dayText(duration)} ${calendarCounting ? 'calendar' : 'working'} ${duration === 1 ? 'day' : 'days'} · ${calendarCounting ? 'every day in the range counts' : 'weekends and company holidays are skipped'}`}
                        </p>
                    </section>

                    <section className={section} aria-labelledby="step-details">
                        <h2
                            id="step-details"
                            className="text-lg font-bold tracking-tight"
                        >
                            3 · Details
                        </h2>

                        <div className="mt-4">
                            <Label htmlFor="reason">
                                Reason{' '}
                                <span className="font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>

                            <Textarea
                                id="reason"
                                rows={4}
                                className="min-h-32"
                                placeholder="Add context for your approver"
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                            />

                            {form.errors.reason && (
                                <p
                                    role="alert"
                                    className="mt-1.5 text-sm text-destructive"
                                >
                                    {form.errors.reason}
                                </p>
                            )}
                        </div>

                        <div className="mt-5">
                            <Label htmlFor="attachment">
                                Supporting document
                                {attachmentRequired && (
                                    <span className="text-destructive" aria-hidden="true"> *</span>
                                )}{' '}
                                <span className="font-normal text-muted-foreground">
                                    {attachmentRequired
                                        ? '(required for this type)'
                                        : '(optional)'}
                                </span>
                            </Label>

                            <div
                                onDragOver={(event) => {
                                    event.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={(event) => {
                                    event.preventDefault();
                                    setDragging(false);

                                    chooseAttachment(
                                        event.dataTransfer.files?.[0] ?? null,
                                    );
                                }}
                                className={cn(
                                    'flex min-h-20 items-center justify-center rounded-xl border-2 border-dashed px-4 py-5 text-center text-[15px] text-muted-foreground transition',
                                    dragging
                                        ? 'border-primary bg-secondary/50'
                                        : attachmentError || form.errors.attachment
                                          ? 'border-destructive'
                                          : 'border-input',
                                )}
                            >
                                {form.data.attachment ? (
                                    <span className="inline-flex items-center gap-2 font-semibold text-foreground">
                                        {form.data.attachment.name}

                                        <button
                                            type="button"
                                            aria-label="Remove file"
                                            onClick={removeAttachment}
                                            className="grid size-6 place-items-center rounded-md hover:bg-secondary"
                                        >
                                            <X className="size-4" />
                                        </button>
                                    </span>
                                ) : (
                                    <span>
                                        Drop a PDF or image here, or{' '}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                fileInput.current?.click()
                                            }
                                            className="font-bold text-primary hover:underline"
                                        >
                                            browse
                                        </button>
                                    </span>
                                )}

                                <input
                                    ref={fileInput}
                                    id="attachment"
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    onChange={(event) =>
                                        chooseAttachment(
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </div>

                            <p className="mt-1.5 text-xs text-muted-foreground">
                                PDF or image, max {attachment_max_kb} KB.
                            </p>

                            {(attachmentError || form.errors.attachment) && (
                                <p
                                    role="alert"
                                    className="mt-1.5 text-sm text-destructive"
                                >
                                    {attachmentError ||
                                        form.errors.attachment}
                                </p>
                            )}
                        </div>
                    </section>
                </div>

                <aside
                    className="rounded-2xl border border-border bg-card p-5 shadow-xs xl:sticky xl:top-6"
                    aria-label="Summary"
                >
                    <h2 className="text-lg font-bold tracking-tight">
                        Summary
                    </h2>

                    <div className="mt-4 flex items-center gap-3">
                        <span className="grid size-11 shrink-0 place-items-center rounded-full bg-secondary text-sm font-bold text-secondary-foreground">
                            {initialsOf(employee.name)}
                        </span>

                        <div className="min-w-0">
                            <p className="truncate font-bold">
                                {employee.name}
                            </p>

                            <p className="truncate text-sm text-muted-foreground">
                                {[employee.number, employee.unit]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                    </div>

                    <dl className="mt-5 space-y-3 text-[15px]">
                        {[
                            ['Type', selected?.name ?? '—'],
                            [
                                'From',
                                form.data.start_date
                                    ? fmt(form.data.start_date, {
                                          weekday: 'short',
                                          day: 'numeric',
                                          month: 'short',
                                      })
                                    : '—',
                            ],
                            [
                                'To',
                                form.data.end_date
                                    ? fmt(form.data.end_date, {
                                          weekday: 'short',
                                          day: 'numeric',
                                          month: 'short',
                                      })
                                    : '—',
                            ],
                            [
                                'Duration',
                                duration === null
                                    ? '—'
                                    : form.data.is_half_day
                                      ? 'Half day'
                                      : `${dayText(duration)} ${calendarCounting ? 'calendar' : 'working'} ${duration === 1 ? 'day' : 'days'}`,
                            ],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="flex items-baseline justify-between gap-3"
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>

                                <dd className="text-right font-bold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    {selected && total !== null && remaining !== null && (
                        <div className="mt-5 rounded-xl bg-secondary/50 p-4">
                            <div className="flex items-baseline justify-between gap-2 text-sm">
                                <span className="text-muted-foreground">
                                    {selected.name.replace(/\s+leave$/i, '')}{' '}
                                    balance
                                </span>

                                <span className="font-bold">
                                    {after === null
                                        ? `${dayText(remaining)} days left`
                                        : `${dayText(remaining)} → ${dayText(after)} days left`}
                                </span>
                            </div>

                            <BalanceBar
                                className="mt-3"
                                total={total}
                                used={alreadyTaken}
                                pending={duration ?? 0}
                                label={`${selected.name} balance`}
                            />
                        </div>
                    )}

                    <Button
                        type="submit"
                        size="lg"
                        className="mt-5 w-full"
                        disabled={!canSubmit}
                    >
                        {form.processing
                            ? 'Submitting...'
                            : 'Submit request'}
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="lg"
                        className="mt-3 w-full"
                        asChild
                    >
                        <Link href="/leave">Cancel</Link>
                    </Button>

                    {selected && (
                        <p className="mt-3 text-center text-sm text-muted-foreground">
                            {selected.requires_approval
                                ? `${approver ?? 'Your approver'} will be asked to approve.`
                                : 'This type is approved automatically.'}
                        </p>
                    )}
                </aside>
            </form>
        </AccessShell>
    );
}
