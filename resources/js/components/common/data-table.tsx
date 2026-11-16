import {
    flexRender,
    getCoreRowModel,
    getFilteredRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useReactTable,
    type ColumnDef,
    type SortingState,
} from '@tanstack/react-table';
import { Link } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import { downloadCsv, type CsvColumn } from '../../lib/csv';
import type { PageLink } from '../../types/crm';
import { IconChevronDown, IconChevronUp, IconDownload, IconSearch } from '../ui/icons';

export type ServerPagination = {
    links: PageLink[];
    from?: number | null;
    to?: number | null;
    total?: number;
};

type Props<T> = {
    columns: ColumnDef<T, unknown>[];
    data: T[];
    getRowId?: (row: T) => string;
    emptyMessage?: string;
    /** Client-side page size when not using Laravel pagination. */
    pageSize?: number;
    /** When set, pagination is driven by Laravel links instead of client paging. */
    serverPagination?: ServerPagination;
    searchPlaceholder?: string;
    /** Controlled search for server-driven lists. When omitted, table filters client-side. */
    searchValue?: string;
    onSearchChange?: (value: string) => void;
    onSearchSubmit?: () => void;
    filters?: ReactNode;
    primaryAction?: ReactNode;
    enableDownload?: boolean;
    csvFilename?: string;
    csvColumns?: CsvColumn<T>[];
};

function cleanLabel(label: string): string {
    return label.replace(/&laquo;\s*/g, '« ').replace(/\s*&raquo;/g, ' »').replace(/&amp;/g, '&');
}

function ServerPager({ pagination }: { pagination: ServerPagination }) {
    const { links, from, to, total } = pagination;

    if (links.length <= 3 && !total) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3 border-t border-border bg-card px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm font-medium text-muted-foreground">
                {typeof from === 'number' && typeof to === 'number' && typeof total === 'number'
                    ? `Showing ${from}–${to} of ${total}`
                    : typeof total === 'number'
                      ? `${total} result${total === 1 ? '' : 's'}`
                      : null}
            </p>
            <nav className="flex flex-wrap items-center gap-1.5" aria-label="Pagination">
                {links.map((link, index) =>
                    link.url ? (
                        <Link
                            key={index}
                            href={link.url}
                            preserveScroll
                            className={`min-w-9 h-9 inline-flex items-center justify-center rounded-lg px-3 text-center text-sm font-semibold transition-all ${
                                link.active
                                    ? 'bg-primary text-primary-foreground shadow-xs'
                                    : 'bg-card text-foreground border border-border hover:bg-secondary hover:text-primary'
                            }`}
                        >
                            {cleanLabel(link.label)}
                        </Link>
                    ) : (
                        <span key={index} className="min-w-9 h-9 inline-flex items-center justify-center px-3 text-center text-sm font-medium text-muted-foreground/50">
                            {cleanLabel(link.label)}
                        </span>
                    ),
                )}
            </nav>
        </div>
    );
}

function ClientPager({
    pageIndex,
    pageCount,
    from,
    to,
    total,
    canPrevious,
    canNext,
    onPrevious,
    onNext,
    onGoto,
}: {
    pageIndex: number;
    pageCount: number;
    from: number;
    to: number;
    total: number;
    canPrevious: boolean;
    canNext: boolean;
    onPrevious: () => void;
    onNext: () => void;
    onGoto: (index: number) => void;
}) {
    if (total === 0) {
        return null;
    }

    const pages = Array.from({ length: pageCount }, (_, index) => index);

    return (
        <div className="flex flex-col gap-3 border-t border-border bg-card px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm font-medium text-muted-foreground">
                Showing {from}–{to} of {total}
            </p>
            <nav className="flex flex-wrap items-center gap-1.5" aria-label="Pagination">
                <button
                    type="button"
                    disabled={!canPrevious}
                    onClick={onPrevious}
                    className="h-9 rounded-lg border border-border bg-card px-3 text-sm font-semibold text-foreground hover:bg-secondary hover:text-primary disabled:cursor-not-allowed disabled:opacity-40 transition-all"
                >
                    Previous
                </button>
                {pages.map((index) => (
                    <button
                        key={index}
                        type="button"
                        onClick={() => onGoto(index)}
                        className={`min-w-9 h-9 rounded-lg px-3 text-sm font-semibold transition-all ${
                            index === pageIndex
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'bg-card text-foreground border border-border hover:bg-secondary hover:text-primary'
                        }`}
                    >
                        {index + 1}
                    </button>
                ))}
                <button
                    type="button"
                    disabled={!canNext}
                    onClick={onNext}
                    className="h-9 rounded-lg border border-border bg-card px-3 text-sm font-semibold text-foreground hover:bg-secondary hover:text-primary disabled:cursor-not-allowed disabled:opacity-40 transition-all"
                >
                    Next
                </button>
            </nav>
        </div>
    );
}

export default function DataTable<T>({
    columns,
    data,
    getRowId,
    emptyMessage = 'No records found.',
    pageSize = 10,
    serverPagination,
    searchPlaceholder = 'Search…',
    searchValue,
    onSearchChange,
    onSearchSubmit,
    filters,
    primaryAction,
    enableDownload = true,
    csvFilename = 'export.csv',
    csvColumns,
}: Props<T>) {
    const [sorting, setSorting] = useState<SortingState>([]);
    const [globalFilter, setGlobalFilter] = useState('');
    const serverDriven = Boolean(serverPagination);
    const controlledSearch = searchValue !== undefined;

    const table = useReactTable({
        data,
        columns,
        state: {
            sorting,
            globalFilter: controlledSearch || serverDriven ? '' : globalFilter,
        },
        onSortingChange: setSorting,
        onGlobalFilterChange: setGlobalFilter,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
        getFilteredRowModel: serverDriven ? undefined : getFilteredRowModel(),
        getPaginationRowModel: serverDriven ? undefined : getPaginationRowModel(),
        getRowId: getRowId ? (row) => getRowId(row) : undefined,
        initialState: {
            pagination: { pageSize },
        },
        manualPagination: serverDriven,
        manualFiltering: serverDriven || controlledSearch,
    });

    const searchDisplay = controlledSearch ? searchValue : globalFilter;

    function handleSearchChange(value: string) {
        if (onSearchChange) {
            onSearchChange(value);
            return;
        }

        if (!serverDriven) {
            setGlobalFilter(value);
            table.setPageIndex(0);
        }
    }

    function handleDownload() {
        const exportRows = serverDriven ? data : table.getFilteredRowModel().rows.map((row) => row.original);

        const exportColumns: CsvColumn<T>[] =
            csvColumns ??
            table
                .getAllLeafColumns()
                .filter((column) => column.id !== 'actions')
                .map((column) => ({
                    header: typeof column.columnDef.header === 'string' ? column.columnDef.header : column.id,
                    value: (row: T) => {
                        const accessorKey = (column.columnDef as { accessorKey?: string }).accessorKey;
                        if (accessorKey) {
                            const value = (row as Record<string, unknown>)[accessorKey];
                            return value === null || value === undefined ? '' : String(value);
                        }

                        const accessorFn = (column.columnDef as { accessorFn?: (original: T) => unknown }).accessorFn;
                        if (accessorFn) {
                            const value = accessorFn(row);
                            return value === null || value === undefined ? '' : String(value);
                        }

                        return '';
                    },
                }));

        downloadCsv(csvFilename, exportColumns, exportRows);
    }

    const filteredTotal = serverDriven ? (serverPagination?.total ?? data.length) : table.getFilteredRowModel().rows.length;
    const pageRows = table.getRowModel().rows;
    const clientFrom = filteredTotal === 0 ? 0 : table.getState().pagination.pageIndex * table.getState().pagination.pageSize + 1;
    const clientTo = Math.min(clientFrom + pageRows.length - 1, filteredTotal);

    return (
        <div className="space-y-4">
            <div className="filter-panel flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                    <label className="relative min-w-0 flex-1 sm:max-w-sm">
                        <span className="sr-only">Search</span>
                        <IconSearch className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={searchDisplay}
                            onChange={(event) => handleSearchChange(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' && onSearchSubmit) {
                                    event.preventDefault();
                                    onSearchSubmit();
                                }
                            }}
                            placeholder={searchPlaceholder}
                            className="h-10 w-full rounded-xl border border-input bg-(--ait-card-header-well) pr-3 pl-10 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-3 focus:ring-primary/15 transition-all"
                        />
                    </label>
                    {filters}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {enableDownload && (
                        <button
                            type="button"
                            onClick={handleDownload}
                            disabled={filteredTotal === 0}
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-border bg-card px-3.5 text-sm font-semibold text-foreground hover:bg-secondary hover:text-primary disabled:cursor-not-allowed disabled:opacity-50 transition-all"
                        >
                            <IconDownload className="size-4 text-muted-foreground" />
                            Download CSV
                        </button>
                    )}
                    {primaryAction}
                </div>
            </div>

            <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-sm">
                        <thead className="card-well border-b border-border bg-(--ait-card-header-well)">
                            {table.getHeaderGroups().map((headerGroup) => (
                                <tr key={headerGroup.id}>
                                    {headerGroup.headers.map((header) => {
                                        const canSort = header.column.getCanSort();
                                        const sorted = header.column.getIsSorted();

                                        return (
                                            <th
                                                key={header.id}
                                                scope="col"
                                                className={`px-6 py-3.5 text-[11px] font-bold tracking-[0.06em] text-foreground uppercase whitespace-nowrap ${
                                                    header.id === 'actions' ? 'text-right' : ''
                                                }`}
                                            >
                                                {header.isPlaceholder ? null : canSort ? (
                                                    <button
                                                        type="button"
                                                        className="inline-flex items-center gap-1.5 hover:text-primary transition-colors"
                                                        onClick={header.column.getToggleSortingHandler()}
                                                    >
                                                        {flexRender(header.column.columnDef.header, header.getContext())}
                                                        {sorted === 'asc' ? (
                                                            <IconChevronUp className="size-3.5 text-primary" />
                                                        ) : sorted === 'desc' ? (
                                                            <IconChevronDown className="size-3.5 text-primary" />
                                                        ) : (
                                                            <span className="text-[#A2BCE2]">
                                                                <IconChevronDown className="size-3.5" />
                                                            </span>
                                                        )}
                                                    </button>
                                                ) : (
                                                    flexRender(header.column.columnDef.header, header.getContext())
                                                )}
                                            </th>
                                        );
                                    })}
                                </tr>
                            ))}
                        </thead>
                        <tbody className="divide-y divide-border/60">
                            {pageRows.length === 0 ? (
                                <tr>
                                    <td colSpan={Math.max(columns.length, 1)} className="px-6 py-12 text-center text-sm font-medium text-muted-foreground">
                                        {emptyMessage}
                                    </td>
                                </tr>
                            ) : (
                                pageRows.map((row) => (
                                    <tr key={row.id} className="transition-colors hover:bg-muted/30">
                                        {row.getVisibleCells().map((cell) => (
                                            <td
                                                key={cell.id}
                                                className={`px-6 py-4 text-foreground ${cell.column.id === 'actions' ? 'text-right' : ''}`}
                                            >
                                                {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                            </td>
                                        ))}
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {serverDriven && serverPagination ? (
                    <ServerPager pagination={serverPagination} />
                ) : (
                    <ClientPager
                        pageIndex={table.getState().pagination.pageIndex}
                        pageCount={table.getPageCount()}
                        from={clientFrom}
                        to={clientTo}
                        total={filteredTotal}
                        canPrevious={table.getCanPreviousPage()}
                        canNext={table.getCanNextPage()}
                        onPrevious={() => table.previousPage()}
                        onNext={() => table.nextPage()}
                        onGoto={(index) => table.setPageIndex(index)}
                    />
                )}
            </div>
        </div>
    );
}
