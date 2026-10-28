import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AccessShell from '@/components/access/access-shell';
import { toIsoUtc } from '@/components/access/ui';
import { FormCard, FormRow } from '@/components/attendance/record-form-parts';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import DateTimeField from '@/components/ui/date-time-field';
import { clock, duration, longDate, shortDateTime, statusName, statusTone } from '@/lib/attendance';

type Props = {
    record: {
        id: number;
        work_date: string;
        status: string;
        check_in_at: string | null;
        check_out_at: string | null;
        note: string | null;
        has_open_break: boolean;
        has_pending_request: boolean;
        break_minutes: number;
        source: string;
    };
    statuses: string[];
};

type FormData = { status: string; check_in_at: string; check_out_at: string; open_break_ended_at: string; note: string; reason: string };

function toLocalInput(value: string | null): string {
    if (value === null) {
        return '';
    }

    const date = new Date(value);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function Line({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-center justify-between gap-4 py-2">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-bold text-foreground">{children}</dd>
        </div>
    );
}

export default function RequestCorrection() {
    const { record, statuses } = usePage<Props>().props;

    const form = useForm<FormData>({
        status: record.status,
        check_in_at: toLocalInput(record.check_in_at),
        check_out_at: toLocalInput(record.check_out_at),
        open_break_ended_at: '',
        note: record.note ?? '',
        reason: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            check_in_at: toIsoUtc(data.check_in_at),
            check_out_at: toIsoUtc(data.check_out_at),
            open_break_ended_at: toIsoUtc(data.open_break_ended_at),
        }));
        form.post(`/attendance/records/${record.id}/corrections`);
    }

    const tone = statusTone(record.status);

    return (
        <AccessShell
            title="Request a correction"
            description={`Record of ${longDate(record.work_date, true)}`}
            breadcrumbs={[{ label: 'HR' }, { label: 'Attendance', href: '/attendance' }, { label: 'Request a correction' }]}
        >
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
                <form onSubmit={submit} noValidate>
                    <FormCard title="What it should say" description="Your record is not changed until someone else approves this request. The original stays in the history.">
                        <div className="grid gap-x-5 gap-y-5 sm:grid-cols-2">
                            <FormRow label="Status" htmlFor="status" error={form.errors.status} className="sm:col-span-2 sm:max-w-[calc(50%-0.625rem)]">
                                <Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}>
                                    <SelectTrigger id="status" aria-invalid={Boolean(form.errors.status)}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {statuses.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {statusName(item)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormRow>

                            <FormRow label="Check in" htmlFor="check_in_at" error={form.errors.check_in_at}>
                                <DateTimeField id="check_in_at" type="datetime-local" value={form.data.check_in_at} display={shortDateTime(form.data.check_in_at)} placeholder="Pick a time" onChange={(value) => form.setData('check_in_at', value)} invalid={Boolean(form.errors.check_in_at)} />
                            </FormRow>
                            <FormRow label="Check out" htmlFor="check_out_at" error={form.errors.check_out_at}>
                                <DateTimeField id="check_out_at" type="datetime-local" value={form.data.check_out_at} display={shortDateTime(form.data.check_out_at)} placeholder="Pick a time" onChange={(value) => form.setData('check_out_at', value)} invalid={Boolean(form.errors.check_out_at)} />
                            </FormRow>

                            {record.has_open_break ? (
                                <FormRow label="Your break ended at" htmlFor="open_break_ended_at" error={form.errors.open_break_ended_at} hint="You have a break that never ended.">
                                    <DateTimeField id="open_break_ended_at" type="datetime-local" value={form.data.open_break_ended_at} display={shortDateTime(form.data.open_break_ended_at)} placeholder="Pick a time" onChange={(value) => form.setData('open_break_ended_at', value)} invalid={Boolean(form.errors.open_break_ended_at)} />
                                </FormRow>
                            ) : (
                                <div className="hidden sm:block" />
                            )}
                            <FormRow label="Note (optional)" htmlFor="note" error={form.errors.note} className={record.has_open_break ? undefined : 'sm:col-start-1 sm:col-end-3'}>
                                <Input id="note" placeholder="Anything the reviewer should know" value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} aria-invalid={Boolean(form.errors.note)} />
                            </FormRow>

                            <FormRow label="Why does it need correcting?" htmlFor="reason" error={form.errors.reason} hint="Required. The reviewer sees this." className="sm:col-span-2">
                                <Input id="reason" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} aria-invalid={Boolean(form.errors.reason)} />
                            </FormRow>
                        </div>

                        <div className="mt-6 flex flex-wrap items-center gap-3">
                            <Button type="submit" size="lg" disabled={form.processing || record.has_pending_request}>
                                {form.processing ? 'Sending...' : 'Submit request'}
                            </Button>
                            <Button type="button" variant="outline" size="lg" asChild>
                                <Link href="/attendance">Cancel</Link>
                            </Button>
                        </div>
                    </FormCard>
                </form>

                <div className="space-y-4">
                    <aside className="rounded-2xl border border-border bg-card p-6 shadow-xs" aria-label="Current record">
                        <h2 className="text-lg font-bold tracking-tight text-foreground">Current record</h2>
                        <Badge variant={tone === 'green' ? 'default' : tone === 'slate' ? 'muted' : 'accent'} className={tone === 'red' ? 'mt-3 bg-red-50 text-red-700' : 'mt-3'}>
                            {statusName(record.status)}
                        </Badge>
                        <dl className="mt-3 divide-y-0 text-sm">
                            <Line label="Check in">{clock(record.check_in_at)}</Line>
                            <Line label="Check out">{record.check_out_at === null ? '—' : clock(record.check_out_at)}</Line>
                            <Line label="Breaks">{duration(record.break_minutes)}</Line>
                            <Line label="Source">
                                <span className="inline-flex h-7 items-center rounded-md bg-muted px-2.5 text-xs font-semibold text-[#33466b]">{statusName(record.source)}</span>
                            </Line>
                        </dl>
                    </aside>

                    <p className="rounded-2xl bg-brand-amber-soft px-5 py-4 text-sm leading-relaxed text-brand-amber-ink">
                        <strong className="font-bold">One request at a time.</strong> If a request is already pending for this day, the submit button is disabled until it is decided or cancelled.
                    </p>
                </div>
            </div>
        </AccessShell>
    );
}
