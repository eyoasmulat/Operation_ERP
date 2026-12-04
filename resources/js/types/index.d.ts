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
        warning?: string | null;
    };
    crmOptions?: CrmOptions;
    notifications?: {
        unread_count: number;
    };
    /** Finance setup checklist state; only present on finance* requests. */
    financeSetup?: FinanceSetupStatus | null;
    errors?: Record<string, string>;
};

export type FinanceSetupMissingAccount = { role: string; code: string; name: string };

export type FinanceSetupWarning = { key: string; message: string };

export type FinanceSetupStatus = {
    ready: boolean;
    missing_account_roles: string[];
    missing_accounts: FinanceSetupMissingAccount[];
    has_open_period_for_today: boolean;
    open_period: { name: string; starts_on: string; ends_on: string } | null;
    warnings: FinanceSetupWarning[];
};

export type AuthenticatedProps = SharedProps & {
    auth: SharedProps['auth'] & { user: AuthUser };
};

export type Option = { id: number; name: string; value?: string; label?: string };
