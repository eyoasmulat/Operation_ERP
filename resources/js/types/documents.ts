export type FormOptions = {
    types: { id: number; name: string; slug: string }[];
    categories: { id: number; name: string; slug: string }[];
    units: { id: number; name: string }[];
    users: { id: number; name: string }[];
    reviewers: { id: number; name: string }[];
    confidentiality: string[];
    canAssignOwner: boolean;
    canMarkConfidential: boolean;
    maxKb: number;
    mimes: string[];
    linkTypes: string[];
};

export const LINK_LABELS: Record<string, string> = { project: 'Project', task: 'Task', ticket: 'Ticket', employee: 'Employee' };

export const formatSize = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
