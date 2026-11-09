import { IconSearch } from '../ui/icons';

export type ToolbarFilter = {
    name: string;
    label: string;
    options: { value: string; label: string }[];
};

type Props = {
    search: string;
    onSearch: (value: string) => void;
    placeholder?: string;
    filters?: ToolbarFilter[];
    values?: Record<string, string>;
    onFilter?: (name: string, value: string) => void;
};

/** Search box plus filter pills in one row, like the CRM mockups. Drives a YajraTable through its `search` and `params` props. */
export default function ListToolbar({ search, onSearch, placeholder = 'Search…', filters = [], values = {}, onFilter }: Props) {
    return (
        <div className="filter-panel mb-4 flex flex-wrap items-center gap-3">
            <div className="relative min-w-[16rem] flex-1">
                <IconSearch className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    type="search"
                    value={search}
                    onChange={(event) => onSearch(event.target.value)}
                    placeholder={placeholder}
                    aria-label={placeholder}
                    className="block h-10 w-full rounded-[10px] border border-input bg-(--ait-card-header-well) pr-3 pl-10 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
                />
            </div>
            {filters.map((filter) => (
                <select
                    key={filter.name}
                    aria-label={filter.label}
                    value={values[filter.name] ?? ''}
                    onChange={(event) => onFilter?.(filter.name, event.target.value)}
                    className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-sm font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
                >
                    <option value="">{filter.label}: All</option>
                    {filter.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {filter.label}: {option.label}
                        </option>
                    ))}
                </select>
            ))}
        </div>
    );
}
