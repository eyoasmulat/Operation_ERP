import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { FilterCheck, FilterSelect, recordOptions } from '@/components/common/filter-select';
import MeetingCalendar from '@/components/meetings/meeting-calendar';
import MeetingScheduleModal from '@/components/meetings/meeting-schedule-modal';
import { Button } from '@/components/shadcn/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';

type PageProps = {
    filters: {
        search: string;
        status: string;
        project: number | null;
        unit: number | null;
        task: number | null;
        mine: boolean;
    };
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean };
};

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'meeting_number', title: 'Meeting' },
    { data: 'starts_at', title: 'When', searchable: false },
    { data: 'scope', title: 'Scope', orderable: false, searchable: false },
    { data: 'organizer', title: 'Organizer', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'people', title: 'People / actions', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function MeetingsIndex() {
    const { filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [view, setView] = useState('calendar');
    const [schedule, setSchedule] = useState<{ date: string | null } | null>(null);

    // task comes from the URL (?task=) when arriving from a task; the server derives its project.
    const params = { status, unit, project, task: filters.task === null ? '' : String(filters.task), mine: mine ? '1' : '' };

    return (
        <AccessShell
            title="Meetings"
            description="Schedule meetings, capture notes and decisions, and track follow-up action items."
            actions={
                can.create && (
                    <Button onClick={() => setSchedule({ date: null })}>
                        <Plus /> Schedule meeting
                    </Button>
                )
            }
        >
            <div className="flex flex-wrap items-center gap-3">
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Unit" value={unit} onChange={setUnit} options={units.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterSelect label="Project" value={project} onChange={setProject} className="w-auto min-w-48" options={projects.map((item) => ({ value: String(item.id), label: item.label }))} />
                <FilterCheck id="meetings-mine" label="My meetings" checked={mine} onChange={setMine} />
            </div>

            <Tabs value={view} onValueChange={setView}>
                <div className="border-b border-border">
                    <TabsList aria-label="Meeting views">
                        <TabsTrigger value="calendar">Calendar</TabsTrigger>
                        <TabsTrigger value="list">List</TabsTrigger>
                    </TabsList>
                </div>

                <TabsContent value="calendar">
                    <MeetingCalendar params={params} onSchedule={can.create ? (date) => setSchedule({ date }) : undefined} />
                </TabsContent>

                <TabsContent value="list">
                    {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: newest first until the user sorts. */}
                    <YajraTable
                        ajaxUrl="/meetings/data"
                        columns={columns}
                        order={null}
                        variant="cards"
                        params={params}
                        emptyMessage="No meetings to show."
                        searchPlaceholder="Search by title or number"
                    />
                </TabsContent>
            </Tabs>

            {can.create && <MeetingScheduleModal open={schedule !== null} onOpenChange={(open) => !open && setSchedule(null)} initialDate={schedule?.date} />}

            <p className="text-xs text-muted-foreground">
                Need the full form?{' '}
                <Link href="/meetings/create" className="font-semibold text-primary hover:underline">
                    Open it as a page
                </Link>
                .
            </p>
        </AccessShell>
    );
}
