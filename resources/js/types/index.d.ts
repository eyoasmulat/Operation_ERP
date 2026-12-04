export type AuthUser = {
    id: number;
    name: string;
    email: string;
};

export type CrmOptionPair = { value: string; label: string };

export type CrmOptions = {
    leadStatuses: CrmOptionPair[];
    customerStatuses: CrmOptionPair[];
    partyTypes: CrmOptionPair[];
    activityTypes: CrmOptionPair[];
    activityStatuses: CrmOptionPair[];
    entityTypes: CrmOptionPair[];
    ticketStatuses: CrmOptionPair[];
    customFieldTypes: CrmOptionPair[];
    ticketPriorities: CrmOptionPair[];
    currencies: CrmOptionPair[];
    defaultCurrency: string;
};

export type SharedProps = {
    auth: {
        user: AuthUser | null;
        employee_id: number | null;
        permissions: string[];
        is_unit_lead: boolean;
    };
    flash: {
        status?: string | null;
        success?: string | null;
        error?: string | null;
    };
    crmOptions?: CrmOptions;
    notifications?: {
        unread_count: number;
    };
    errors?: Record<string, string>;
};

export type AuthenticatedProps = SharedProps & {
    auth: SharedProps['auth'] & { user: AuthUser };
};

export type Option = { id: number; name: string; value?: string; label?: string };
