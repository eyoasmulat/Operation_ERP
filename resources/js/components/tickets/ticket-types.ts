export type TicketCategoryOption = {
    id: number;
    code: string;
    name: string;
    color: string | null;
};

export type TicketFieldDefinitionOption = {
    id: number;
    key: string;
    name: string;
    field_type: 'text' | 'textarea' | 'number' | 'date' | 'select' | 'phone' | 'email' | 'boolean' | string;
    placeholder: string | null;
    options: string[] | null;
    is_required: boolean;
    is_filterable: boolean;
    show_in_table: boolean;
};

export type TicketSelectOption = {
    id: number;
    label: string;
    project_id?: number;
};

export type TicketTypeOption = {
    id: number;
    name: string;
    code?: string;
    kind: string;
    is_active?: boolean;
};

export type TicketAttachmentItem = {
    id: number;
    original_name: string;
    mime_type: string | null;
    size_bytes: number;
    kind: string;
    uploaded_by: string | null;
    created_at: string | null;
    download_url: string;
};

export type TicketDynamicFieldValueItem = {
    id: number;
    definition_id: number;
    key: string | null;
    name: string | null;
    value: string | null;
};

export type TicketQuickPayload = {
    ticket: {
        id: number;
        ticket_number: string;
        title: string;
        description: string | null;
        status: string;
        status_label: string;
        severity: string;
        priority: string;
        type: { id: number; name: string; code: string; kind: string } | null;
        category: { id: number; name: string; code: string; color: string | null } | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        task: { id: number; label: string } | null;
        customer: { id: number; label: string } | null;
        reporter: string | null;
        owner: string | null;
        reviewer: string | null;
        assignees: { id: number; name: string }[];
        reported_on: string | null;
        target_resolution_on: string | null;
        overdue: boolean;
        closed: boolean;
        sla_status?: string | null;
        sla_breached?: boolean;
        field_values: TicketDynamicFieldValueItem[];
        attachments: TicketAttachmentItem[];
        comments: {
            id: number;
            body: string;
            visibility?: 'public' | 'internal';
            mentioned_user_ids?: number[];
            by: string | null;
            at: string | null;
        }[];
    };
    next_statuses: { key: string; label: string }[];
    can: { update: boolean; changeStatus: boolean; comment: boolean };
};
