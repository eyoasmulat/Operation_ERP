export function meetingStatusTone(status: string): 'green' | 'amber' | 'red' | 'slate' | 'indigo' {
    switch (status) {
        case 'completed':
            return 'green';
        case 'cancelled':
            return 'red';
        case 'scheduled':
            return 'indigo';
        case 'draft':
            return 'slate';
        default:
            return 'amber';
    }
}

export function actionItemStatusTone(status: string): 'green' | 'amber' | 'red' | 'slate' | 'indigo' {
    switch (status) {
        case 'done':
            return 'green';
        case 'cancelled':
            return 'red';
        case 'open':
            return 'amber';
        default:
            return 'slate';
    }
}
