
import { router } from '@inertiajs/react';
import DataTable from 'datatables.net';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

export type YajraColumn = {
    data: string;
    title: string;
    orderable?: boolean;
    searchable?: boolean;
    columnSearchable?: boolean;
    className?: string;
    /**
     * Report cells: the value is plain text (so search and sort stay correct) and an optional
     * `_href_<data>` field on the same row becomes an in-app link.
     */
    reportCell?: boolean;
};

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatReportCellDisplay(data: unknown, href?: unknown, isStatusColumn?: boolean): string {
    if (data === null || data === undefined || data === '') {
        return '<span class="text-muted-foreground/50 font-normal">—</span>';
    }

    const raw = String(data).trim();
    const hrefAttr = typeof href === 'string' && href.startsWith('/') && !href.startsWith('//')
        ? `data-inertia-link href="${escapeHtml(href)}"`
        : null;

    // 1. Percentage check: e.g. "85%", "100%", "42.5%", "0%"
    if (/^-?\d+(\.\d+)?\s*%$/.test(raw)) {
        const num = parseFloat(raw);
        if (!isNaN(num)) {
            const clamped = Math.max(0, Math.min(100, num));
            const bar = `<div class="inline-flex items-center gap-2 font-medium"><div class="h-2 w-16 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700/80"><div class="h-full rounded-full bg-linear-to-r from-[#0057C6] to-[#4DA3FF]" style="width:${clamped}%"></div></div><span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-bold tabular-nums text-foreground bg-muted/60 border border-border/60 shadow-2xs">${escapeHtml(raw)}</span></div>`;
            return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${bar}</a>` : bar;
        }
    }

    // 2. Status / State badges with indicator dots matching CRM report page
    const lower = raw.toLowerCase().replace(/[-_]/g, ' ');

    // Good / Positive status
    if (/^(completed|won|active|qualified|delivered|on track|passed|approved|released|signed|verified|live|resolved|achieved|paid)$/.test(lower)) {
        const badge = `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/25 shadow-2xs"><span class="size-1.5 rounded-full bg-emerald-500"></span><span>${escapeHtml(raw)}</span></span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${badge}</a>` : badge;
    }

    // Bad / Negative / High-Risk status
    if (/^(overdue|lost|disqualified|missed|delayed|risk|at risk|failed|breached|high|urgent|critical|rejected|terminated|churned|stagnant)$/.test(lower)) {
        const badge = `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/25 shadow-2xs"><span class="size-1.5 rounded-full bg-rose-500"></span><span>${escapeHtml(raw)}</span></span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${badge}</a>` : badge;
    }

    // Warning / In-Progress / Review status
    if (/^(in progress|pending|review|in review|medium|draft|submitted|carry over|scheduled|waiting|working)$/.test(lower)) {
        const badge = `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/25 shadow-2xs"><span class="size-1.5 rounded-full bg-amber-500"></span><span>${escapeHtml(raw)}</span></span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${badge}</a>` : badge;
    }

    // Info / Neutral status
    if (/^(new|open|low|normal|planned|staged|closed|archived)$/.test(lower)) {
        const badge = `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/25 shadow-2xs"><span class="size-1.5 rounded-full bg-blue-500"></span><span>${escapeHtml(raw)}</span></span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${badge}</a>` : badge;
    }

    // 3. Monetary / Currency values (e.g. "ETB 1,200", "$ 500", "USD 3,000")
    if (/^(ETB|\$|USD|EUR|GBP)\s*[\d,]+(\.\d+)?$/i.test(raw) || /^[\d,]+(\.\d+)?\s*(ETB|USD|EUR)$/i.test(raw)) {
        const chip = `<span class="inline-flex items-center rounded-lg px-2 py-0.5 text-xs font-bold tabular-nums text-foreground bg-muted/40 border border-border/70 shadow-2xs">${escapeHtml(raw)}</span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${chip}</a>` : chip;
    }

    // 4. Fallback badge for status/priority/severity/state columns
    if (isStatusColumn) {
        const badge = `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold bg-slate-500/10 text-slate-700 dark:text-slate-300 border border-slate-500/25 shadow-2xs"><span class="size-1.5 rounded-full bg-slate-400"></span><span>${escapeHtml(raw)}</span></span>`;
        return hrefAttr ? `<a ${hrefAttr} class="hover:opacity-85 inline-block">${badge}</a>` : badge;
    }

    // 5. Default plain text or linked text
    if (hrefAttr) {
        return `<a ${hrefAttr} class="font-semibold text-[#0057C6] hover:underline">${escapeHtml(raw)}</a>`;
    }

    return escapeHtml(raw);
}

export type YajraTableHandle = {
    search: (value?: string) => string;
    order: () => [number, 'asc' | 'desc'][];
    clearSearch: () => void;
    reload: (resetPaging?: boolean) => void;
    getOrderParams: () => { sort?: string; direction?: 'asc' | 'desc' };
};

type TableApi = {
    ajax: { reload: (callback?: null, resetPaging?: boolean) => void };
    destroy: (remove?: boolean) => void;
    on: (event: string, handler: () => void) => void;
    search: {
        (): string;
        (value: string): { draw: (resetPaging?: boolean) => void };
    };
    column: (index: number) => {
        search: {
            (): string;
            (value: string): { draw: (resetPaging?: boolean) => void };
        };
    };
    order: () => [number, 'asc' | 'desc'][];
};

type Props = {
    /** Endpoint that returns Yajra/DataTables JSON (relative URL, same origin). */
    ajaxUrl: string;
    columns: YajraColumn[];
    /** [columnIndex, direction]. Defaults to first column ascending; null keeps the server's own order. */
    order?: [number, 'asc' | 'desc'] | null;
    pageLength?: number;
    emptyMessage?: string;
    searchPlaceholder?: string;
    /** Extra query parameters sent with every request (e.g. filter selects). Changing them reloads from page 1. */
    params?: Record<string, string>;
    /** Change this number to reload the current page of results (e.g. after a modal action succeeded). */
    reloadKey?: number;
    /**
     * 'cards' keeps the real DataTable (server-side paging, search, sorting) but draws each row as a separate card;
     * 'grid' lays one-cell rows (cards) out two to a line; 'plain' is the table without its own border, for use inside another card.
     */
    variant?: 'table' | 'cards' | 'grid' | 'plain';
    /** 'full' = search + page size + paging; 'paging' = paging only; 'none' = a plain, unsorted list with no controls. */
    controls?: 'full' | 'paging' | 'none';
    /** Plural noun for the footer ("Showing 1 to 7 of 168 records") and the page-size label ("Show 15"). Default DataTables wording when omitted. */
    itemsLabel?: string;
    /** Extra controls (e.g. filter selects) drawn inside the table's own top row, right after the search box. */
    toolbar?: ReactNode;
    /** Called for clicks on [data-action] elements inside the table. */
    onAction?: (action: string, data: DOMStringMap, element: HTMLElement) => void;
    /** Called when the table is initialized, providing programmatic access to search, order, and reload without DOM scraping. */
    onReady?: (handle: YajraTableHandle) => void;
    /**
     * When set (even to ''), the built-in search box and page-size control are hidden and the page supplies its own
     * search input: pass its (debounced) text here and the table searches on the server and goes back to page 1.
     */
    search?: string;
    /** Whether to render per-column search inputs under column headers. */
    columnSearch?: boolean;
};

/**
 * Classic jQuery DataTables (server-side, powered by Yajra) inside a React/Inertia page.
 *
 * React never renders the <table>: it is created and destroyed imperatively so jQuery and
 * React do not fight over the same DOM. Cell HTML comes from the server (escaped by Yajra
 * unless the column is listed in rawColumns). Elements in that HTML can opt in to React/Inertia:
 *   <a data-inertia-link href="/x">        -> client-side visit, no full page reload
 *   <button data-inertia-post="/x/action"> -> Inertia POST, then the table reloads in place
 *   <button data-action="name" data-id="1"> -> onAction('name', dataset), e.g. to open a modal
 *   <time data-local-time datetime="ISO">     -> rewritten to the viewer's local clock time after each draw
 *   <time data-local-datetime datetime="ISO"> -> rewritten to the viewer's local "23 Oct 2026, 08:41" after each draw
 *
 * Pass `columns` as a stable (module-level) constant; they are read once when the table is created.
 */
export default function YajraTable({
    ajaxUrl,
    columns,
    order = [0, 'asc'],
    pageLength = 15,
    emptyMessage = 'No records found.',
    searchPlaceholder = 'Search…',
    params,
    reloadKey = 0,
    variant = 'table',
    controls = 'full',
    itemsLabel,
    toolbar,
    onAction,
    onReady,
    search,
    columnSearch = false,
}: Props) {
    const containerRef = useRef<HTMLDivElement>(null);
    const tableRef = useRef<TableApi | null>(null);
    const paramsRef = useRef(params);
    const onActionRef = useRef(onAction);
    const onReadyRef = useRef(onReady);
    const columnsRef = useRef(columns);
    const [toolbarSlot, setToolbarSlot] = useState<HTMLElement | null>(null);

    // Keep the latest values readable from inside DataTables callbacks without rebuilding the table.
    useEffect(() => {
        paramsRef.current = params;
        onActionRef.current = onAction;
        onReadyRef.current = onReady;
        columnsRef.current = columns;
    });

    useEffect(() => {
        const container = containerRef.current;

        if (!container) {
            return;
        }

        const tableElement = document.createElement('table');
        tableElement.className = 'yajra-table';

        if (columnSearch) {
            const thead = document.createElement('thead');
            const headerRow = document.createElement('tr');
            const searchRow = document.createElement('tr');
            searchRow.className = 'dt-column-search-row border-t border-border/60 bg-muted/20';

            columns.forEach((column, idx) => {
                const th = document.createElement('th');
                th.textContent = column.title;
                if (column.className) {
                    th.className = column.className;
                }
                headerRow.appendChild(th);

                const searchTh = document.createElement('th');
                searchTh.className = 'p-1.5 font-normal';
                if (column.searchable !== false && column.columnSearchable !== false && column.data !== 'actions') {
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.placeholder = `${column.title}...`;
                    input.setAttribute('aria-label', `Search ${column.title}`);
                    input.dataset.colIdx = String(idx);
                    input.className = 'h-7 w-full min-w-[70px] rounded-md border border-input bg-card px-2 text-xs font-normal text-foreground placeholder:text-muted-foreground/50 focus:border-ring focus:outline-none';
                    searchTh.appendChild(input);
                }
                searchRow.appendChild(searchTh);
            });

            thead.appendChild(headerRow);
            thead.appendChild(searchRow);
            tableElement.appendChild(thead);
        }

        container.appendChild(tableElement);

        const table = new DataTable(tableElement, {
            serverSide: true,
            processing: true,
            orderCellsTop: columnSearch,
            ajax: {
                url: ajaxUrl,
                type: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                data: (request: Record<string, unknown>) => {
                    Object.assign(request, paramsRef.current ?? {});
                },
                // Session expired or CSRF/session mismatch: reload so Laravel sends the user to login.
                error: (xhr: { status: number }) => {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                },
            },

            columns: columns.map((column) => ({
                data: column.data,
                name: column.data,
                title: column.title,
                orderable: column.orderable ?? true,
                searchable: column.searchable ?? true,
                className: column.className,
                ...(column.reportCell
                    ? {
                        render: (data: unknown, type: string, row: Record<string, unknown>) => {
                            if (type !== 'display') {
                                return data === null || data === undefined ? '' : String(data);
                            }

                            const href = row[`_href_${column.data}`];
                            const isStatusColumn = /(^|_)(status|priority|severity|state)($|_)/i.test(column.data) || /status|priority|severity|state/i.test(column.title ?? '');
                            return formatReportCellDisplay(data, href, isStatusColumn);
                        },
                    }
                    : {}),
            })),

            order: order === null ? [] : [order],

            ...(controls === 'none'
                ? {
                    paging: false,
                    searching: false,
                    lengthChange: false,
                    info: false,
                    ordering: false,
                }
                : {}),

            ...(controls === 'paging'
                ? {
                    layout: {
                        topStart: null,
                        topEnd: null,
                    },
                }
                : {}),

            pageLength,

            lengthMenu: Array.from(
                new Set([10, 15, 20, 25, 50, pageLength]),
            ).sort((a, b) => a - b),

            language: {
                emptyTable: emptyMessage,
                zeroRecords: emptyMessage,
                search: '',
                searchPlaceholder,

                ...(itemsLabel
                    ? {
                        lengthMenu: 'Show _MENU_',
                        info: `Showing _START_ to _END_ of _TOTAL_ ${itemsLabel}`,
                        infoEmpty: `Showing 0 of 0 ${itemsLabel}`,
                        infoFiltered: '(filtered from _MAX_)',
                    }
                    : {}),
            },
        }) as unknown as TableApi;

        tableRef.current = table;

        const handle: YajraTableHandle = {
            search: (value?: string) => {
                if (typeof value === 'string') {
                    (table.search(value) as {
                        draw: (resetPaging?: boolean) => void;
                    }).draw(true);

                    return value;
                }

                const res = table.search();
                return typeof res === 'string' ? res : '';
            },

            order: () => {
                return (
                    (table.order() as unknown as [
                        number,
                        'asc' | 'desc',
                    ][]) ?? []
                );
            },

            clearSearch: () => {
                if (columnSearch) {
                    tableElement.querySelectorAll<HTMLInputElement>('.dt-column-search-row input[data-col-idx]').forEach((input) => {
                        input.value = '';
                        table.column(Number(input.dataset.colIdx)).search('');
                    });
                }
                (table.search('') as { draw: (resetPaging?: boolean) => void }).draw(true);
            },

            reload: (resetPaging = false) => {
                table.ajax.reload(undefined, resetPaging);
            },

            getOrderParams: () => {
                const orders =
                    (table.order() as unknown as [
                        number,
                        'asc' | 'desc',
                    ][]) ?? [];

                if (!orders.length) {
                    return {};
                }

                const [colIdx, direction] = orders[0];
                const col = columnsRef.current[colIdx];

                if (!col) {
                    return {};
                }

                return {
                    sort: col.data,
                    direction,
                };
            },
        };

        if (columnSearch) {
            const searchInputs = tableElement.querySelectorAll<HTMLInputElement>('.dt-column-search-row input[data-col-idx]');
            searchInputs.forEach((input) => {
                const colIdx = Number(input.dataset.colIdx);
                let timeout: ReturnType<typeof setTimeout>;
                input.addEventListener('input', () => {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => {
                        table.column(colIdx).search(input.value).draw();
                    }, 300);
                });
                input.addEventListener('click', (e) => e.stopPropagation());
                input.addEventListener('keydown', (e) => e.stopPropagation());
            });
        }

        onReadyRef.current?.(handle);

        // Filters passed as toolbar live beside the search box through a React portal.
        const slot = document.createElement('div');
        slot.className = 'dt-toolbar-slot';

        const searchElement = container.querySelector('.dt-search');

        if (searchElement) {
            searchElement.after(slot);
            setToolbarSlot(slot);
        } else {
            const topRow =
                container.querySelector('.dt-layout-row:first-child') ||
                container.querySelector('.dt-container');

            if (topRow) {
                topRow.appendChild(slot);
                setToolbarSlot(slot);
            }
        }

        // Display local time after each DataTables draw.
        table.on('draw.dt', () => {
            container
                .querySelectorAll<HTMLTimeElement>('time[data-local-time]')
                .forEach((element) => {
                    const moment = new Date(
                        element.getAttribute('datetime') ?? '',
                    );

                    if (!Number.isNaN(moment.getTime())) {
                        element.textContent = moment.toLocaleTimeString([], {
                            hour: '2-digit',
                            minute: '2-digit',
                        });
                    }
                });

            // Display local date and time.
            container
                .querySelectorAll<HTMLTimeElement>('time[data-local-datetime]')
                .forEach((element) => {
                    const moment = new Date(
                        element.getAttribute('datetime') ?? '',
                    );

                    if (!Number.isNaN(moment.getTime())) {
                        const pad = (n: number) =>
                            String(n).padStart(2, '0');

                        const month = moment.toLocaleDateString('en-GB', {
                            month: 'short',
                        });

                        element.textContent = `${moment.getDate()} ${month} ${moment.getFullYear()}, ${pad(moment.getHours())}:${pad(moment.getMinutes())}`;
                    }
                });
        });

        function onClick(event: MouseEvent) {
            const target = event.target as HTMLElement;

            const postButton = target.closest<HTMLElement>(
                '[data-inertia-post]',
            );

            if (postButton?.dataset.inertiaPost) {
                event.preventDefault();

                router.post(
                    postButton.dataset.inertiaPost,
                    {},
                    {
                        preserveScroll: true,
                        onSuccess: () =>
                            table.ajax.reload(undefined, false),
                    },
                );

                return;
            }

            const actionButton = target.closest<HTMLElement>(
                '[data-action]',
            );

            if (actionButton?.dataset.action) {
                if (actionButton.tagName === 'SELECT') {
                    return;
                }

                event.preventDefault();

                onActionRef.current?.(
                    actionButton.dataset.action,
                    actionButton.dataset,
                    actionButton,
                );

                return;
            }

            const link = target.closest<HTMLAnchorElement>(
                'a[data-inertia-link]',
            );

            if (link) {
                event.preventDefault();
                router.visit(link.href);
            }
        }

        function onChange(event: Event) {
            const target = event.target as HTMLElement;
            const select = target.closest<HTMLSelectElement>('select[data-action]');
            if (select?.dataset.action) {
                onActionRef.current?.(select.dataset.action, select.dataset, select);
            }
        }

        container.addEventListener('click', onClick);
        container.addEventListener('change', onChange);

        return () => {
            container.removeEventListener('click', onClick);
            container.removeEventListener('change', onChange);
            tableRef.current = null;
            table.destroy(true);
            container.replaceChildren();
        };

        // columns/emptyMessage etc. are intentionally read once; only a new endpoint rebuilds the table.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ajaxUrl]);

    // External search box.
    const lastSearch = useRef(search);

    useEffect(() => {
        if (lastSearch.current === search) {
            return;
        }

        lastSearch.current = search;
        tableRef.current?.search(search ?? '').draw(true);
    }, [search]);

    // Reload when filters change or when the page requests a refresh.
    const paramsKey = JSON.stringify(params ?? {});
    const previous = useRef({ paramsKey, reloadKey });

    useEffect(() => {
        const before = previous.current;
        previous.current = { paramsKey, reloadKey };

        if (!tableRef.current) {
            return;
        }

        if (before.paramsKey !== paramsKey) {
            tableRef.current.ajax.reload(undefined, true);
        } else if (before.reloadKey !== reloadKey) {
            tableRef.current.ajax.reload(undefined, false);
        }
    }, [paramsKey, reloadKey]);

    return (
        <>
            <div
                ref={containerRef}
                className={
                    variant === 'cards'
                        ? 'yajra-table-container yajra-cards'
                        : variant === 'grid'
                            ? 'yajra-table-container yajra-grid'
                            : variant === 'plain'
                                ? 'yajra-table-container'
                                : 'yajra-table-container overflow-clip rounded-2xl border border-border bg-card'
                }
            />

            {toolbar &&
                toolbarSlot &&
                createPortal(toolbar, toolbarSlot)}
        </>
    );
}
