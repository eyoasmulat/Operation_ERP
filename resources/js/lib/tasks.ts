import type { ProjectTone } from './projects';

export const taskStatusTone = (status: string): ProjectTone => {
    switch (status) {
        case 'completed':
            return 'green';
        case 'in_progress':
        case 'in_review':
            return 'indigo';
        case 'blocked':
            return 'amber';
        case 'cancelled':
            return 'red';
        default:
            return 'slate';
    }
};
