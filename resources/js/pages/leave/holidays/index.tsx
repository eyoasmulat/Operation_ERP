import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import HolidayCalendar, { type Holiday } from '../../../components/hr/holiday-calendar';
import HolidayFormModal from '../../../components/hr/holiday-form-modal';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';

type HolidaysProps = { holidays: Holiday[]; year: number; years: number[] };

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'date', title: 'Date', searchable: false },
    { data: 'name', title: 'Holiday' },
    { data: 'weekday', title: 'Weekday', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function LeaveHolidaysIndex() {
    const { holidays, year: initialYear, years } = usePage<HolidaysProps>().props;
    const [year, setYear] = useState(String(initialYear));
    const [reloadKey, setReloadKey] = useState(0);
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<{ id: number; name: string; date: string } | null>(null);

    const reload = () => setReloadKey((key) => key + 1);

    function onAction(action: string, data: DOMStringMap) {
        if (action === 'remove-holiday') {
            setRemoving({ id: Number(data.id), name: data.name ?? '', date: data.date ?? '' });
        }
    }

    function confirmRemove() {
        if (removing) {
            router.delete(`/leave/holidays/${removing.id}`, { preserveScroll: true, onSuccess: reload });
        }

        setRemoving(null);
    }

    return (
        <AccessShell
            title="Company holidays"
            description="Working-day leave skips these dates, in addition to weekends."
            breadcrumbs={[{ label: 'HR' }, { label: 'Leave', href: '/leave' }, { label: 'Company holidays' }]}
            actions={
                <>
                    <Button variant="outline" asChild>
                        <Link href="/leave/types">Leave types</Link>
                    </Button>
                    <Button onClick={() => setAdding(true)}>
                        <Plus /> Add holiday
                    </Button>
                </>
            }
        >
            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <YajraTable
                    variant="table"
                    ajaxUrl="/leave/holidays/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={15}
                    params={{ year }}
                    reloadKey={reloadKey}
                    onAction={onAction}
                    emptyMessage="No holidays in this year."
                    searchPlaceholder="Search holidays"
                    toolbar={
                        <Select value={year} onValueChange={setYear}>
                            <SelectTrigger size="sm" aria-label="Year" className="h-9 w-auto min-w-32 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent sideOffset={8}>
                                {years.map((item) => (
                                    <SelectItem key={item} value={String(item)}>
                                        Year: {item}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    }
                />

                <div className="lg:sticky lg:top-6">
                    <HolidayCalendar holidays={holidays} year={Number(year)} onRemove={(holiday) => setRemoving({ id: holiday.id, name: holiday.name, date: holiday.date })} />
                </div>
            </div>

            <HolidayFormModal open={adding} onOpenChange={setAdding} onSaved={reload} />

            <AlertDialog open={removing !== null} onOpenChange={(open) => !open && setRemoving(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove {removing?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {removing?.date} will count as a normal working day again for future leave requests.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={confirmRemove}>Remove holiday</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
