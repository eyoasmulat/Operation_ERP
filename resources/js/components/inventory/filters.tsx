import type { ReactNode } from 'react';
import { CalendarDays, Search } from 'lucide-react';
import { inputClass } from '@/components/access/ui';

export type InventoryFilters = {
    content: string;
    from: string;
    to: string;
};

export const emptyInventoryFilters: InventoryFilters = {
    content: '',
    from: '',
    to: '',
};

type Props = {
    filters: InventoryFilters;
    onChange: (filters: InventoryFilters) => void;
    contentPlaceholder?: string;
    children?: ReactNode;
};

export default function InventoryFilterBar({ filters, onChange, contentPlaceholder = 'Search by name, code or reference...', children }: Props) {
    const update = (key: keyof InventoryFilters, value: string): void => {
        onChange({ ...filters, [key]: value });
    };

    const fieldClass = inputClass + ' pl-9';

    return (
        <section className="mb-6 rounded-2xl border border-border bg-card p-4 shadow-xs">
            <div className="grid gap-3 md:grid-cols-3">
                <div className="space-y-1.5">
                    <label htmlFor="inventory-filter-content" className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Content
                    </label>
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            id="inventory-filter-content"
                            type="search"
                            value={filters.content}
                            onChange={(event) => update('content', event.target.value)}
                            placeholder={contentPlaceholder}
                            className={fieldClass}
                        />
                    </div>
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="inventory-filter-from" className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Created from
                    </label>
                    <div className="relative">
                        <CalendarDays className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            id="inventory-filter-from"
                            type="date"
                            value={filters.from}
                            max={filters.to || undefined}
                            onChange={(event) => update('from', event.target.value)}
                            className={fieldClass}
                        />
                    </div>
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="inventory-filter-to" className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Created to
                    </label>
                    <div className="relative">
                        <CalendarDays className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            id="inventory-filter-to"
                            type="date"
                            value={filters.to}
                            min={filters.from || undefined}
                            onChange={(event) => update('to', event.target.value)}
                            className={fieldClass}
                        />
                    </div>
                </div>
            </div>

            {children && <div className="mt-3 grid gap-3 border-t border-border pt-3 md:grid-cols-3">{children}</div>}
        </section>
    );
}

function dateValue(value: string | null | undefined): string {
    return value ? value.slice(0, 10) : '';
}

export function matchesInventoryFilters(
    filters: InventoryFilters,
    createdAt: string | null | undefined,
    searchableValues: Array<string | number | null | undefined>
): boolean {
    const created = dateValue(createdAt);

    if (filters.from && (!created || created < filters.from)) {
        return false;
    }

    if (filters.to && (!created || created > filters.to)) {
        return false;
    }

    const term = filters.content.trim().toLowerCase();

    if (term === '') {
        return true;
    }

    return searchableValues.some((value) => String(value ?? '').toLowerCase().includes(term));
}
