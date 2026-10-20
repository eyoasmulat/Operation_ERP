export function planStatusTone(status: string): 'green' | 'amber' | 'red' | 'slate' | 'indigo' {
    switch (status) {
        case 'closed':
            return 'green';
        case 'cancelled':
            return 'red';
        case 'active':
            return 'indigo';
        case 'pending_approval':
            return 'amber';
        default:
            return 'slate';
    }
}

export function commitmentStatusTone(status: string): 'green' | 'amber' | 'red' | 'slate' | 'indigo' {
    switch (status) {
        case 'approved':
            return 'green';
        case 'missed':
        case 'cancelled':
            return 'red';
        case 'submitted':
            return 'indigo';
        case 'returned':
        case 'in_progress':
            return 'amber';
        default:
            return 'slate';
    }
}
