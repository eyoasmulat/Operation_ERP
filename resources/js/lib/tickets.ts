export function ticketStatusTone(status: string): 'green' | 'amber' | 'red' | 'slate' | 'indigo' {
    switch (status) {
        case 'closed':
        case 'resolved':
            return 'green';
        case 'blocked':
        case 'cancelled':
            return 'red';
        case 'in_progress':
        case 'reopened':
            return 'indigo';
        case 'triaged':
        case 'waiting_customer':
            return 'amber';
        default:
            return 'slate';
    }
}
