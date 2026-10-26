import { Badge } from '@/components/access/ui';

const labels: Record<string, string> = {
    draft: 'Draft',
    self_assessment: 'Self-assessment',
    manager_assessment: 'Manager assessment',
    pending_approval: 'Awaiting approval',
    returned: 'Returned',
    approved: 'Approved',
    released: 'Released',
    cancelled: 'Cancelled',
    // Statuses of the first (MVP) version, kept so old links and exports still read well.
    in_progress: 'In progress',
    completed: 'Completed',
};

export const reviewStatusLabel = (status: string) => labels[status] ?? status;

export default function ReviewStatusBadge({ status }: { status: string }) {
    const tone = status === 'released' || status === 'completed' ? 'green' : status === 'returned' || status === 'pending_approval' ? 'amber' : status === 'cancelled' ? 'slate' : 'slate';

    return <Badge tone={tone}>{reviewStatusLabel(status)}</Badge>;
}
