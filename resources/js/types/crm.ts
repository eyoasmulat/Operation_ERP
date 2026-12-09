export type Option = { id: number; name: string; sublabel?: string | null };

export type StatusOption = { key?: string; value?: string; label: string };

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

export type Paginator<T> = Paginated<T>;

export type Filters = {
    search?: string;
    status?: string;
    party_type?: string;
    organization_id?: string | number;
    sort?: string;
    direction?: string;
    q?: string;
    type?: string;
    stage?: string;
};

export type CustomFieldOptionRow = {
    id?: number;
    label: string;
    value: string;
    sort_order?: number;
    is_active?: boolean;
};

export type FieldDefinition = {
    id: number;
    entity_type: string;
    name: string;
    key: string;
    field_type: string;
    is_required: boolean;
    is_active: boolean;
    sort_order: number;
    options?: CustomFieldOptionRow[];
};

export type PipelineStageRow = {
    id: number;
    name: string;
    slug: string;
    sort_order: number;
    win_probability: number;
    is_won: boolean;
    is_lost: boolean;
    color?: string;
    is_active: boolean;
    allowed_next_stages: { id: number }[];
};

export type CrmLookups = {
    users?: Option[];
    organizationalUnits?: Option[];
    sources?: Option[];
    organizations?: OrganizationRow[];
    contacts?: ContactRow[];
    customers?: Array<CustomerRow & { name?: string; party_type?: string; organization_id?: number | null; contact_id?: number | null }>;
    leads?: Array<{ id: number; name: string; organization_id?: number | null; contact_id?: number | null; company_name?: string | null }>;
    stages?: { id: number; name: string; slug?: string }[];
    products?: {
        id: number;
        name: string;
        sku?: string;
        unit_price?: number;
        currency?: string;
        plans?: {
            id: number;
            product_id: number;
            name: string;
            code?: string | null;
            billing_cycle: string;
            unit_price: number | string;
            currency: string;
        }[];
    }[];
    projects?: { id: number; name: string; project_number?: string; code?: string; status?: string }[];
    fieldDefinitions?: FieldDefinition[];
    lookupOptions?: {
        organization_types?: { id: number; value: string; code: string; label: string; name?: string; color?: string }[];
        industries?: { id: number; value: string; code: string; label: string; name?: string; color?: string }[];
        closed_lost_reasons?: { id: number; value: string; code: string; label: string; name?: string; color?: string }[];
        document_categories?: { id: number; value: string; code: string; label: string; name?: string; color?: string }[];
    };
};

export type Activity = {
    id: number;
    type: string;
    subject: string;
    due_at: string | null;
    completed_at: string | null;
};

export type ActivityRow = Activity & {
    number?: string;
    status?: string;
    body?: string | null;
    related_type?: string;
    related_id?: number;
    owner?: { id: number; name: string } | null;
    assigned_to?: { id: number; name: string } | null;
};

export type OpportunityLine = {
    product_id: string;
    product_plan_id?: string | number | null;
    plan_name?: string | null;
    description?: string;
    quantity: string;
    unit_price: string;
    discount_amount?: string;
    line_total?: string;
    currency?: string;
    currency_code?: string;
};

export type LeadSummary = {
    id: number;
    number: string;
    first_name: string;
    last_name: string;
    company_name: string | null;
    email: string | null;
    status: string;
    status_label: string;
    source: string | null;
    created_at: string;
};

export type LeadDetail = {
    id: number;
    number: string;
    first_name: string;
    last_name: string;
    company_name: string | null;
    email: string | null;
    phone: string | null;
    notes: string | null;
    qualification_notes?: string | null;
    disqualification_reason?: string | null;
    status: string | { value: string };
    status_label?: string;
    organization_id?: number | null;
    contact_id?: number | null;
    customer_id?: number | null;
    assigned_to_id?: number | null;
    source: { id: number; name: string } | null;
    organization?: OrganizationRow | null;
    contact?: ContactRow | null;
    first_touch_campaign?: { id: number; name: string; number: string; code?: string | null } | null;
    last_touch_campaign?: { id: number; name: string; number: string; code?: string | null } | null;
    first_touch_campaign_id?: number | null;
    last_touch_campaign_id?: number | null;
    owner: { id: number; name: string; email?: string } | null;
    assigned_to?: { id: number; name: string; email?: string } | null;
    assignedTo?: { id: number; name: string; email?: string } | null;
    organizational_unit_id?: number | null;
    organizational_unit?: { id: number; name: string } | null;
    first_response_at?: string | null;
    first_response_channel?: string | null;
    first_response_by?: { id: number; name: string } | null;
    last_contacted_at?: string | null;
    last_contacted_channel?: string | null;
    converted_customer?: { id: number; number?: string; customer_number?: string; party_type?: string } | null;
    customer?: { id: number; number?: string; customer_number?: string; party_type?: string } | null;
    converted_opportunity?: { id: number; number: string; name?: string } | null;
    activities?: unknown[];
    opportunities?: Array<{
        id: number;
        number: string;
        name: string;
        estimated_amount?: number | string | null;
        stage?: { id: number; name: string; color?: string } | null;
        created_at?: string;
    }>;
    score_badge?: 'hot' | 'warm' | 'cold' | string | null;
    numerical_score?: number | null;
    score_source?: 'manual' | 'auto' | string | null;
    qualification_progress?: number | null;
    products?: {
        id: number;
        name: string;
        sku?: string | null;
        unit_price?: number | string | null;
        currency?: string | null;
        pivot?: {
            product_plan_id?: number | null;
            plan_name?: string | null;
            description?: string | null;
            quantity?: number | string | null;
            unit_price?: number | string | null;
            discount_amount?: number | string | null;
            sort_order?: number | null;
        };
    }[];
    created_at: string;
};

export type DuplicateLeadCandidate = {
    type: 'lead';
    id: number;
    number: string;
    name: string;
    first_name?: string;
    last_name?: string;
    email: string | null;
    phone: string | null;
    company_name: string | null;
    title?: string | null;
    status: string;
    score?: number | null;
    score_badge?: string | null;
    owner_name?: string | null;
    assigned_to_name?: string | null;
    activities_count: number;
    opportunities_count: number;
    created_at?: string | null;
    notes?: string | null;
    match_reasons: string[];
    label: string;
};

export type LeadFormData = {
    first_name: string;
    last_name: string;
    company_name: string;
    email: string;
    phone: string;
    source_id: string;
    owner_id: string;
    organizational_unit_id?: string;
    notes: string;
    status?: string;
    line_items?: OpportunityLine[];
    custom_fields?: Record<string, any>;
};

export type OrganizationRow = {
    id: number;
    number?: string;
    name: string;
    legal_name?: string | null;
    tax_identifier?: string | null;
    country_code?: string | null;
    address_line_1?: string | null;
    address_line_2?: string | null;
    region?: string | null;
    postal_code?: string | null;
    is_active?: boolean;
    email?: string | null;
    phone?: string | null;
    city?: string | null;
    country?: string | null;
    website?: string | null;
    industry?: string | null;
    industry_id?: number | null;
    organization_type_id?: number | null;
    address?: string | null;
    notes?: string | null;
    owner_id?: number | null;
    owner?: { id: number; name: string } | null;
    customer?: { id: number; number: string } | null;
    customers?: { id: number; number: string }[];
};

export type ContactRow = {
    id: number;
    number?: string;
    first_name: string;
    last_name: string;
    email?: string | null;
    phone?: string | null;
    mobile_phone?: string | null;
    department?: string | null;
    preferred_contact_method?: string | null;
    is_active?: boolean;
    title?: string | null;
    notes?: string | null;
    organization_id?: number | null;
    organization?: { id: number; name: string } | null;
    owner?: { id: number; name: string } | null;
    customer?: { id: number; number: string } | null;
};

export type ContactSummary = {
    id: number;
    number?: string;
    first_name: string;
    last_name: string;
    organization?: { id: number; name: string } | string | null;
    email: string | null;
    phone: string | null;
    mobile_phone?: string | null;
    department?: string | null;
    title?: string | null;
};

export type ContactFormData = {
    first_name: string;
    last_name: string;
    organization_id: string;
    email: string;
    phone: string;
    title: string;
    notes: string;
    custom_fields?: Record<string, any>;
};

export type CustomerRow = {
    id: number;
    number: string;
    party_type?: string;
    status?: string;
    customer_since?: string | null;
    notes?: string | null;
    organization?: { id: number; name: string } | null;
    contact?: { id: number; first_name: string; last_name: string; email?: string | null; phone?: string | null } | null;
    owner?: { id: number; name: string } | null;
};

export type CustomerSummary = {
    id: number;
    number: string;
    party_type?: string;
    organization?: { id: number; name: string } | string | null;
    contact?: { id: number; first_name: string; last_name: string } | null;
    status: string;
    status_label?: string;
    customer_since?: string | null;
    created_at?: string;
};

export type CustomerDetail = {
    id: number;
    number: string;
    party_type?: string;
    status: string;
    status_label?: string;
    customer_since?: string | null;
    owner?: { id: number; name: string } | string | null;
    notes: string | null;
    organization?: { id: number; name: string } | string | null;
    contact?: {
        id: number;
        first_name: string;
        last_name: string;
        email: string | null;
        phone: string | null;
    } | null;
    created_at: string;
};

export type CustomerFormData = {
    party_type: string;
    organization_id: string;
    contact_id: string;
    status: string;
    notes: string;
    custom_fields?: Record<string, any>;
};

export type OpportunityRow = {
    id: number;
    number: string;
    name: string;
    opportunity_status?: string;
    estimated_amount?: number | string;
    probability?: number | string | null;
    currency?: string;
    expected_close_date?: string | null;
    actual_close_date?: string | null;
    organizational_unit_id?: number | null;
    organizational_unit?: { id: number; name: string } | null;
    notes?: string | null;
    stage?: { id: number; name: string; slug?: string } | null;
    customer?: CustomerRow | null;
    organization?: OrganizationRow | null;
    primary_contact?: ContactRow | null;
    owner?: { id: number; name: string } | null;
    assigned_to?: { id: number; name: string } | null;
    line_items?: Array<{
        id?: number;
        product_id?: number | null;
        product_plan_id?: number | null;
        plan_name?: string | null;
        product_name?: string | null;
        product_sku?: string | null;
        description?: string | null;
        quantity: number | string;
        unit_price: number | string;
        discount_amount?: number | string;
        line_total?: number | string;
        currency_code?: string;
    }>;
};

export type TicketRow = {
    id: number;
    number: string;
    subject: string;
    body?: string | null;
    status: string;
    priority: string;
    customer?: CustomerRow | null;
    assigned_to?: { id: number; name: string } | null;
    creator?: { id: number; name: string } | null;
    comments?: Array<{ id: number; body: string; user?: { id: number; name: string } | null; created_at?: string }>;
};

export type TicketFormData = {
    customer_id: string;
    subject: string;
    body: string;
    priority: string;
    assigned_to_id: string;
};

export type ActivityFormData = {
    type: string;
    subject: string;
    body: string;
    status: string;
    due_at: string;
    outcome: string;
    duration_minutes: string;
    location: string;
    related_type: string;
    related_id: string;
    owner_id: string;
    assigned_to_id: string;
    participant_ids: number[];
};
