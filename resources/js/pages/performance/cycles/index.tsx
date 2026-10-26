import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, primaryButton } from '@/components/access/ui';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CycleForm, { emptyCycle } from '@/components/performance/cycle-form';
import type { Option } from '@/types/performance';

type Props = { can: { manage: boolean }; options: { units: Option[]; employees: Option[]; criteria: Option[] } };

const columns: YajraColumn[] = [
    { data: 'name', title: 'Cycle', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'progress', title: 'Progress', searchable: false, orderable: false },
    { data: 'due', title: 'Deadlines', searchable: false, orderable: false },
];

export default function Cycles() {
    const { can, options } = usePage<Props>().props;
    const [creating, setCreating] = useState(false);
    const form = useForm(emptyCycle());

    return (
        <AccessShell title="Review cycles" description="A cycle is a review period with its own deadlines, participants and criteria." actions={can.manage && <button className={primaryButton} onClick={() => setCreating((v) => !v)}>New cycle</button>}>
            <div className="flex gap-4 text-sm font-semibold text-primary"><Link href="/performance" className="hover:underline">All performance</Link>{can.manage && <Link href="/performance/criteria" className="hover:underline">Rating criteria</Link>}</div>
            {creating && <Card title="New cycle" description="Created as a draft. Open it to create the reviews."><CycleForm form={form} options={options} submitLabel="Create cycle" onSubmit={() => form.post('/performance/cycles')} /></Card>}
            <div className="overflow-x-auto"><YajraTable ajaxUrl="/performance/cycles/data" columns={columns} order={null} emptyMessage="No cycles yet." /></div>
        </AccessShell>
    );
}
