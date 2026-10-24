import type { ProjectTone } from './projects';

export const taskStatusTone = (status: string): ProjectTone => {
    switch (status) {
        case 'completed':
            return 'green';
        case 'in_progress':
        case 'in_review':
        case 'reviewed':
            return 'indigo';
        case 'blocked':
            return 'amber';
        case 'cancelled':
        case 'rejected':
            return 'red';
        default:
            return 'slate';
    }
};
