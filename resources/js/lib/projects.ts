export type ProjectTone = 'green' | 'amber' | 'red' | 'slate' | 'indigo';

export const humanize = (key: string): string => {
    const text = key.replace(/_/g, ' ');

    return text.charAt(0).toUpperCase() + text.slice(1);
};

export const projectStatusTone = (status: string): ProjectTone => {
    switch (status) {
        case 'active':
        case 'completed':
            return 'green';
        case 'at_risk':
        case 'on_hold':
            return 'amber';
        case 'cancelled':
            return 'red';
        case 'planned':
            return 'indigo';
        default:
            return 'slate';
    }
};

export const priorityTone = (priority: string): ProjectTone => {
    switch (priority) {
        case 'critical':
            return 'red';
        case 'high':
            return 'amber';
        default:
            return 'slate';
    }
};

export const itemStatusTone = (status: string): ProjectTone => {
    switch (status) {
        case 'completed':
        case 'accepted':
            return 'green';
        case 'in_progress':
        case 'delivered':
            return 'indigo';
        case 'cancelled':
            return 'red';
        default:
            return 'slate';
    }
};

export const fileSize = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
