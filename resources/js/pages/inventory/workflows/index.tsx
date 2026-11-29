import { useState } from 'react';
import { Head } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { Notice, Panel, Workflow, type WorkflowStep } from '@/components/inventory/ui';

type WorkflowTab = {
    key: string;
    label: string;
    title: string;
    steps: WorkflowStep[];
    notice: string;
};

const tabs: WorkflowTab[] = [
    {
        key: 'item',
        label: 'Item lifecycle',
        title: 'Individually managed item',
        steps: [
            { label: 'Available', note: 'Can assign', state: 'done' },
            { label: 'Assigned', note: 'Holder', state: 'current' },
            { label: 'Returned', note: 'Inspect' },
            { label: 'Available / Damaged / Maintenance', note: 'Inspection result' },
            { label: 'Retired', note: 'Approved' },
            { label: 'Disposed', note: 'Final' },
        ],
        notice:
            'Allowed transitions: Available → Assigned, Under Maintenance, Lost, Damaged or Retired. Assigned → Available after return, Lost or Damaged. Retired → Disposed. Disposed is final. Quantity-based stock uses calculated stock status, not this lifecycle.',
    },
    {
        key: 'request',
        label: 'Material request',
        title: 'Material request',
        steps: [
            { label: 'Draft', note: 'Edit', state: 'done' },
            { label: 'Submitted', note: 'Approval queue', state: 'current' },
            { label: 'Approved / Rejected', note: 'Reserve / reason' },
            { label: 'Partially Fulfilled', note: 'Partial issue' },
            { label: 'Fulfilled', note: 'All issued' },
            { label: 'Closed', note: 'Confirmed' },
        ],
        notice: 'Approval reserves quantity. Rejection requires a reason. Actual stock decreases only on issue, not on approval.',
    },
    {
        key: 'transfer',
        label: 'Transfer',
        title: 'Stock transfer',
        steps: [
            { label: 'Draft', note: 'Prepare', state: 'done' },
            { label: 'In Transit', note: 'Dispatch', state: 'current' },
            { label: 'Received', note: 'Confirm' },
            { label: 'Cancelled', note: 'Before dispatch' },
        ],
        notice: 'Dispatch records source stock-out; receipt records destination stock-in. In-transit stock is unavailable at both locations.',
    },
    {
        key: 'maintenance',
        label: 'Maintenance',
        title: 'Maintenance',
        steps: [
            { label: 'Reported', note: 'Issue recorded', state: 'done' },
            { label: 'Pending', note: 'Waiting assignment', state: 'current' },
            { label: 'In Progress', note: 'Being repaired' },
            { label: 'Completed', note: 'Work finished' },
            { label: 'Cancelled', note: 'Not proceeding' },
        ],
        notice:
            "Starting maintenance changes the individual item's status to Under Maintenance and blocks assignment. Completion returns it to Available or sends it to Retired.",
    },
];

export default function InventoryWorkflowsIndex() {
    const [activeKey, setActiveKey] = useState('item');
    const active = tabs.find((tab) => tab.key === activeKey) ?? tabs[0];

    return (
        <AccessShell
            title="Status Workflows"
            description="Backend services must validate every transition and record it in the ERP audit log."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Status Workflows' }]}
        >
            <Head title="Status Workflows - Inventory" />

            <Panel>
                <div className="mb-4 flex flex-wrap gap-2 border-b border-border pb-3">
                    {tabs.map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => setActiveKey(tab.key)}
                            className={`rounded-lg px-3 py-2 text-xs font-bold transition ${
                                tab.key === activeKey
                                    ? 'bg-[#075db8] text-white shadow-sm'
                                    : 'bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                            aria-pressed={tab.key === activeKey}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                <h2 className="text-base font-bold text-foreground">{active.title}</h2>
                <Workflow steps={active.steps} />
                <Notice>{active.notice}</Notice>
            </Panel>
        </AccessShell>
    );
}
