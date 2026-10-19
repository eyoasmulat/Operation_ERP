export type Option = { id: number; name: string };

export type StatusOption = { key: string; label: string };

export type PageLink = { url: string | null; label: string; active: boolean };

export type Paginated<T> = {
    data: T[];
    links: PageLink[];
    total: number;
    from?: number | null;
    to?: number | null;
    current_page?: number;
    last_page?: number;
    per_page?: number;
};

export type Activity = {
    id: number;
    type: string;
    subject: string;
    due_at: string | null;
    completed_at: string | null;
};

export type LeadSummary = {
    id: number;
    lead_number: string;
    name: string;
    company_name: string | null;
    email: string | null;
    status: string;
    status_label: string;
    source: string | null;
    created_at: string;
};

export type LeadDetail = {
    id: number;
    lead_number: string;
    name: string;
    company_name: string | null;
    email: string | null;
    phone: string | null;
    notes: string | null;
    status: string;
    status_label: string;
    source: string | null;
    owner: string | null;
    contact: { id: number; name: string } | null;
    customer: { id: number; customer_number: string } | null;
    created_at: string;
};

export type LeadFormData = {
    name: string;
    company_name: string;
    email: string;
    phone: string;
    lead_source_id: string;
    owner_id: string;
    notes: string;
};

export type ContactSummary = {
    id: number;
    name: string;
    organization: string | null;
    email: string | null;
    phone: string | null;
    job_title: string | null;
};

export type ContactFormData = {
    name: string;
    organization_name: string;
    email: string;
    phone: string;
    job_title: string;
};

export type CustomerSummary = {
    id: number;
    customer_number: string;
    organization: string;
    primary_contact: string | null;
    status: string;
    status_label: string;
    created_at: string;
};

export type CustomerDetail = {
    id: number;
    customer_number: string;
    organization: string;
    status: string;
    status_label: string;
    owner: string | null;
    notes: string | null;
    primary_contact: { id: number; name: string; email: string | null; phone: string | null } | null;
    created_at: string;
};

export type CustomerFormData = {
    organization_name: string;
    primary_contact_id: string;
    notes: string;
};
