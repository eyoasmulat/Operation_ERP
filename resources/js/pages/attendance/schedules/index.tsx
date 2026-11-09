import { router, usePage } from '@inertiajs/react';
import { CalendarOff, Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import AssignScheduleModal from '../../../components/attendance/assign-schedule-modal';
import AttendanceNav from '../../../components/attendance/attendance-nav';
import ScheduleFormModal, { type ScheduleRow } from '../../../components/attendance/schedule-form-modal';
import RowActionMenu from '../../../components/common/row-action-menu';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import { DropdownMenuItem } from '../../../components/shadcn/dropdown-menu';

type Props = {
    assignable: { id: number; name: string }[];
    options: { timezones: string[]; units: { id: number; name: string }[]; employees: { id: number; label: string }[] };
    today: string;
    default_timezone: string;
    has_default: boolean;
};

// Stable module-level constants: the tables read these once when they are created.
const scheduleColumns: YajraColumn[] = [
    { data: 'schedule', title: 'Schedule', orderable: false, searchable: false },
    { data: 'hours', title: 'Hours', orderable: false, searchable: false },
    { data: 'days', title: 'Days', orderable: false, searchable: false },
    { data: 'grace', title: 'Grace', orderable: false, searchable: false },
    { data: 'timezone', title: 'Timezone', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const assignmentColumns: YajraColumn[] = [
    { data: 'schedule', title: 'Schedule', orderable: false, searchable: false },
    { data: 'assigned_to', title: 'Assigned to', orderable: false, searchable: false },
    { data: 'from', title: 'From', orderable: false, searchable: false },
    { data: 'to', title: 'To', orderable: false, searchable: false },
    { data: 'type', title: 'Type', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function WorkSchedules() {
    const { assignable, options, today, default_timezone, has_default } = usePage<Props>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [form, setForm] = useState<{ editing: ScheduleRow | null } | null>(null);
    const [assigning, setAssigning] = useState(false);
    const [menu, setMenu] = useState<{ id: number; rect: DOMRect } | null>(null);

    const reload = () => setReloadKey((key) => key + 1);

    function onScheduleAction(action: string, data: DOMStringMap) {
        if (action !== 'edit') {
            return;
        }

        setForm({
            editing: {
                id: Number(data.id),
                name: data.name ?? '',
                startTime: data.startTime ?? '',
                endTime: data.endTime ?? '',
                workingDays: (data.workingDays ?? '').split(',').filter(Boolean).map(Number),
                graceMinutes: data.graceMinutes ?? '',
                timezone: data.timezone ?? '',
                breakMinutes: data.breakMinutes ?? '0',
                isDefault: data.isDefault === '1',
            },
        });
    }

    function onAssignmentAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action === 'row-menu') {
            setMenu({ id: Number(data.id), rect: element.getBoundingClientRect() });
        }
    }

    return (
        <AccessShell
            title="Work schedules"
            description="Working hours live here, not in code. Changing a schedule never rewrites attendance already recorded."
            breadcrumbs={[{ label: 'HR' }, { label: 'Attendance', href: '/attendance' }, { label: 'Work schedules' }]}
            actions={
                <>
                    <Button variant="outline" onClick={() => setAssigning(true)}>
                        Assign schedule
                    </Button>
                    <Button onClick={() => setForm({ editing: null })}>
                        <Plus /> New schedule
                    </Button>
                </>
            }
        >
            <AttendanceNav current="schedules" />

            {!has_default && (
                <section className="rounded-2xl border border-border bg-card p-6">
                    <h2 className="text-base font-bold tracking-tight">First-time setup</h2>
                    <p className="mt-1 text-sm text-muted-foreground">No default schedule exists yet. Create it, then configure and activate it. Attendance stays paused until that is done.</p>
                    <Button className="mt-4" onClick={() => router.post('/attendance/schedules/initialize')}>
                        Create the default schedule
                    </Button>
                </section>
            )}

            <YajraTable ajaxUrl="/attendance/schedules/data" columns={scheduleColumns} order={null} variant="table" controls="none" reloadKey={reloadKey} onAction={onScheduleAction} emptyMessage="No work schedules yet." />

            <section className="rounded-2xl border border-border bg-card" aria-label="Assignments">
                <div className="px-7 pt-6 pb-4">
                    <h2 className="text-xl font-bold tracking-tight text-foreground">Assignments</h2>
                    <p className="mt-1 text-sm text-muted-foreground">An employee&rsquo;s own assignment wins over their unit&rsquo;s, and a unit&rsquo;s over the default.</p>
                </div>
                <YajraTable
                    ajaxUrl="/attendance/schedules/assignments/data"
                    columns={assignmentColumns}
                    order={null}
                    variant="plain"
                    controls="none"
                    reloadKey={reloadKey}
                    onAction={onAssignmentAction}
                    emptyMessage="Nothing is assigned yet."
                />
            </section>

            {menu && (
                <RowActionMenu rect={menu.rect} onClose={() => setMenu(null)} className="w-52">
                    <DropdownMenuItem
                        className="text-red-700 focus:bg-red-50 focus:text-red-700"
                        onSelect={() => router.post(`/attendance/schedules/assignments/${menu.id}/end`, {}, { preserveScroll: true, onSuccess: reload })}
                    >
                        <CalendarOff /> End today
                    </DropdownMenuItem>
                </RowActionMenu>
            )}

            <ScheduleFormModal
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
                editing={form?.editing ?? null}
                timezones={options.timezones}
                defaultTimezone={default_timezone}
                onSaved={reload}
            />

            <AssignScheduleModal open={assigning} onOpenChange={setAssigning} schedules={assignable} units={options.units} employees={options.employees} today={today} onSaved={reload} />
        </AccessShell>
    );
}
