import { usePage } from '@inertiajs/react';
import type { CrmOptions, SharedProps } from '../types';

const empty: CrmOptions = {
    leadStatuses: [],
    customerStatuses: [],
    partyTypes: [],
    activityTypes: [],
    activityStatuses: [],
    entityTypes: [],
    ticketStatuses: [],
    customFieldTypes: [],
    ticketPriorities: [],
    currencies: [],
    defaultCurrency: 'ETB',
};

export function useCrmOptions(): CrmOptions {
    return usePage<SharedProps>().props.crmOptions ?? empty;
}
