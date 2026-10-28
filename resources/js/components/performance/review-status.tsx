import { Badge } from '@/components/access/ui';

const labels: Record<string, string> = {
    draft: 'Draft',
    self_assessment: 'Self-assessment',
    manager_assessment: 'Manager assessment',
    pending_approval: 'Approval',
    returned: 'Returned',
    approved: 'Approved',
    released: 'Released',
    cancelled: 'Cancelled',
    // Statuses of the first (MVP) version, kept so old links and exports still read well.
    in_progress: 'In progress',
    completed: 'Completed',
};

const tones: Record<string, 'green' | 'amber' | 'red' | 'slate' | 'indigo' | 'purple'> = {
    draft: 'slate',
    self_assessment: 'amber',
    manager_assessment: 'indigo',
    pending_approval: 'purple',
    returned: 'amber',
    approved: 'purple',
    released: 'green',
    cancelled: 'slate',
    in_progress: 'indigo',
    completed: 'green',
};

export const reviewStatusLabel = (status: string) => labels[status] ?? status;

export default function ReviewStatusBadge({ status, overdue = false }: { status: string; overdue?: boolean }) {
    if (overdue) {
        return <Badge tone="red">Overdue</Badge>;
    }

    return <Badge tone={tones[status] ?? 'slate'}>{reviewStatusLabel(status)}</Badge>;
}
