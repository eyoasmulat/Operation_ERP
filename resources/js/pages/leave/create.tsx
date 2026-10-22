import { FormEvent } from 'react';
import { Calendar, Clock, FileText, Info, User } from 'lucide-react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '../../components/access/ui';
import { Button } from '@/components/shadcn/button';
import { Card as ShadcnCard, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { Progress } from '@/components/shadcn/progress';
import { Badge } from '@/components/shadcn/badge';

type LeaveType = {
    id: number;
    name: string;
    annual_days: number | null;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
};
type Balance = { leave_type_id: number; remaining: number | null };

type CreateProps = {
    employee: { id: number; name: string } | null;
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

export default function LeaveCreate() {
    const { employee, types, balances, year, earliest_start, attachment_max_kb } = usePage<CreateProps>().props;
    const form = useForm<FormData>({ leave_type_id: '', start_date: '', end_date: '', is_half_day: false, reason: '', attachment: null });

    const selected = types.find((type) => String(type.id) === form.data.leave_type_id);
    const balance = balances.find((item) => String(item.leave_type_id) === form.data.leave_type_id);
    const countingLabel = selected?.day_counting === 'calendar_days' ? 'calendar days' : 'working days';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/leave', { forceFormData: true });
    }

    function changeStart(value: string) {
        form.setData((data) => ({ ...data, start_date: value, end_date: data.end_date === '' || data.end_date < value || data.is_half_day ? value : data.end_date }));
    }

    function toggleHalfDay(checked: boolean) {
        form.setData((data) => ({ ...data, is_half_day: checked, end_date: checked ? data.start_date : data.end_date }));
    }

    function selectType(typeId: string) {
        form.setData('leave_type_id', typeId);
    }

    const balancePercentage = balance && balance.remaining !== null && selected?.annual_days
        ? Math.round((balance.remaining / selected.annual_days) * 100)
        : null;

    return (
        <AccessShell title="Request leave">
            <Link href="/leave" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to leave
            </Link>

            {employee === null ? (
                <ShadcnCard className="border-amber-200 bg-amber-50">
                    <CardContent className="pt-6">
                        <div className="flex items-start gap-3">
                            <Info className="mt-0.5 h-5 w-5 text-amber-600" />
                            <div>
                                <p className="font-medium text-amber-900">Employee record not linked</p>
                                <p className="mt-1 text-sm text-amber-700">Your login is not linked to an active employee record, so leave cannot be requested. Ask HR to link it.</p>
                            </div>
                        </div>
                    </CardContent>
                </ShadcnCard>
            ) : (
                <form onSubmit={submit} className="space-y-6" noValidate>
                    {/* Employee Info Card */}
                    <ShadcnCard>
                        <CardContent className="pt-6">
                            <div className="flex items-center gap-3">
                                <div className="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10">
                                    <User className="h-6 w-6 text-primary" />
                                </div>
                                <div>
                                    <p className="font-semibold text-foreground">Requesting leave for</p>
                                    <p className="text-sm text-muted-foreground">{employee.name}</p>
                                </div>
                            </div>
                        </CardContent>
                    </ShadcnCard>

                    {/* Leave Type Selection */}
                    <ShadcnCard>
                        <CardHeader>
                            <CardTitle className="text-lg">Select Leave Type</CardTitle>
                            <CardDescription>Choose the type of leave you want to request</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {types.map((type) => {
                                    const isSelected = String(type.id) === form.data.leave_type_id;
                                    const typeBalance = balances.find((b) => String(b.leave_type_id) === String(type.id));
                                    return (
                                        <button
                                            key={type.id}
                                            type="button"
                                            onClick={() => selectType(String(type.id))}
                                            className={`relative flex flex-col items-start gap-2 rounded-xl border-2 p-4 text-left transition-all ${
                                                isSelected
                                                    ? 'border-primary bg-primary/5'
                                                    : 'border-border bg-card hover:border-primary/50 hover:bg-accent/50'
                                            }`}
                                        >
                                            <div className="flex w-full items-center justify-between">
                                                <span className="font-semibold">{type.name}</span>
                                                {isSelected && <Badge variant="default">Selected</Badge>}
                                            </div>
                                            <div className="flex flex-wrap gap-1.5 text-xs text-muted-foreground">
                                                {type.requires_approval && <Badge variant="outline">Needs approval</Badge>}
                                                {type.allows_half_day && <Badge variant="outline">Half day</Badge>}
                                                {type.requires_document && <Badge variant="outline">Document required</Badge>}
                                            </div>
                                            {typeBalance && typeBalance.remaining !== null && (
                                                <div className="mt-2 w-full">
                                                    <div className="flex justify-between text-xs">
                                                        <span className="text-muted-foreground">Balance</span>
                                                        <span className="font-medium">{typeBalance.remaining} days</span>
                                                    </div>
                                                    {type.annual_days && (
                                                        <Progress
                                                            value={(typeBalance.remaining / type.annual_days) * 100}
                                                            className="mt-1 h-1.5"
                                                        />
                                                    )}
                                                </div>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                            {form.errors.leave_type_id && (
                                <p className="mt-2 text-sm text-destructive">{form.errors.leave_type_id}</p>
                            )}
                        </CardContent>
                    </ShadcnCard>

                    {/* Date Selection */}
                    {selected && (
                        <ShadcnCard>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <Calendar className="h-5 w-5" />
                                    Select Dates
                                </CardTitle>
                                <CardDescription>
                                    {selected.day_counting === 'calendar_days'
                                        ? 'Days are counted as calendar days (every day in the range).'
                                        : 'Days are counted as working days. Weekends and company holidays are not counted.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="start_date">First day</Label>
                                        <Input
                                            id="start_date"
                                            type="date"
                                            min={earliest_start}
                                            className={inputClass}
                                            value={form.data.start_date}
                                            onChange={(event) => changeStart(event.target.value)}
                                        />
                                        {form.errors.start_date && (
                                            <p className="text-sm text-destructive">{form.errors.start_date}</p>
                                        )}
                                        <p className="text-xs text-muted-foreground">Earliest allowed: {earliest_start}</p>
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="end_date">Last day</Label>
                                        <Input
                                            id="end_date"
                                            type="date"
                                            min={form.data.start_date || earliest_start}
                                            disabled={form.data.is_half_day}
                                            className={inputClass}
                                            value={form.data.end_date}
                                            onChange={(event) => form.setData('end_date', event.target.value)}
                                        />
                                        {form.errors.end_date && (
                                            <p className="text-sm text-destructive">{form.errors.end_date}</p>
                                        )}
                                    </div>

                                    {selected.allows_half_day && (
                                        <div className="flex items-center gap-3 sm:col-span-2">
                                            <input
                                                type="checkbox"
                                                id="is_half_day"
                                                className="h-4 w-4 rounded border-border text-primary focus:ring-primary"
                                                checked={form.data.is_half_day}
                                                onChange={(event) => toggleHalfDay(event.target.checked)}
                                            />
                                            <Label htmlFor="is_half_day" className="cursor-pointer">
                                                Half request (single date)
                                            </Label>
                                        </div>
                                    )}
                                </div>

                                {/* Balance Info */}
                                {balance && balance.remaining !== null && (
                                    <ShadcnCard className="mt-6 bg-muted/50">
                                        <CardContent className="pt-6">
                                            <div className="flex items-center gap-3">
                                                <Clock className="h-5 w-5 text-muted-foreground" />
                                                <div className="flex-1">
                                                    <div className="flex items-center justify-between">
                                                        <span className="text-sm font-medium">Available balance for {selected.name}</span>
                                                        <span className="text-lg font-bold">{balance.remaining} days</span>
                                                    </div>
                                                    {selected.annual_days && balancePercentage !== null && (
                                                        <Progress value={balancePercentage} className="mt-2 h-2" />
                                                    )}
                                                    <p className="mt-2 text-xs text-muted-foreground">
                                                        Counted in {countingLabel}. {selected.requires_approval ? 'Needs approval.' : 'Approved automatically.'}
                                                    </p>
                                                </div>
                                            </div>
                                        </CardContent>
                                    </ShadcnCard>
                                )}
                            </CardContent>
                        </ShadcnCard>
                    )}

                    {/* Reason and Attachment */}
                    {selected && (
                        <ShadcnCard>
                            <CardHeader>
                                <CardTitle className="text-lg">Additional Details</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-6">
                                <div className="space-y-2">
                                    <Label htmlFor="reason">Reason (optional)</Label>
                                    <Textarea
                                        id="reason"
                                        rows={3}
                                        placeholder="Add any additional context for your leave request..."
                                        className={inputClass}
                                        value={form.data.reason}
                                        onChange={(event) => form.setData('reason', event.target.value)}
                                    />
                                    {form.errors.reason && (
                                        <p className="text-sm text-destructive">{form.errors.reason}</p>
                                    )}
                                </div>

                                {(selected.requires_document || form.data.attachment !== null) && (
                                    <div className="space-y-2">
                                        <Label htmlFor="attachment">
                                            {selected.requires_document ? 'Supporting document' : 'Supporting document (optional)'}
                                        </Label>
                                        <div className="flex items-center gap-3">
                                            <FileText className="h-5 w-5 text-muted-foreground" />
                                            <Input
                                                id="attachment"
                                                type="file"
                                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                                className="flex-1"
                                                onChange={(event) => form.setData('attachment', event.target.files?.[0] ?? null)}
                                            />
                                        </div>
                                        {form.errors.attachment && (
                                            <p className="text-sm text-destructive">{form.errors.attachment}</p>
                                        )}
                                        <p className="text-xs text-muted-foreground">PDF or image, max {attachment_max_kb} KB.</p>
                                    </div>
                                )}
                            </CardContent>
                        </ShadcnCard>
                    )}

                    <Button type="submit" className={primaryButton} disabled={form.processing || !selected}>
                        {form.processing ? 'Submitting...' : 'Submit request'}
                    </Button>
                </form>
            )}
        </AccessShell>
    );
}
