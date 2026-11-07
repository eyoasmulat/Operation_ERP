import { router } from '@inertiajs/react';
import {
    Award,
    Briefcase,
    Building2,
    FolderKanban,
    ListChecks,
    Search,
    Target,
    Ticket,
    UserCircle,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { type KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';
import useDebouncedValue from '../../hooks/use-debounced-value';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '../../components/shadcn/dialog';
import { Input } from '../../components/shadcn/input';
import { cn } from '../../lib/utils';

/** Must match `GlobalSearch::MIN_LENGTH` on the server. */
const MIN_LENGTH = 2;
const DEBOUNCE_MS = 250;

type PaletteItem = {
    group: string;
    id: number | string;
    title: string;
    subtitle?: string | null;
    url: string;
};

type PaletteGroup = {
    key: string;
    label: string;
    items: PaletteItem[];
};

const GROUP_ICON: Record<string, LucideIcon> = {
    people: Users,
    projects: FolderKanban,
    tasks: ListChecks,
    tickets: Ticket,
    leads: Target,
    contacts: UserCircle,
    opportunities: Briefcase,
    customers: Award,
    organizations: Building2,
};

const GROUP_TONE: Record<string, string> = {
    people: 'bg-(--status-info-bg) text-(--status-info-ink)',
    projects: 'bg-(--status-info-bg) text-(--status-info-ink)',
    tasks: 'bg-(--status-neutral-bg) text-(--status-neutral-ink)',
    tickets: 'bg-(--status-warn-bg) text-(--status-warn-ink)',
    leads: 'bg-(--status-info-bg) text-(--status-info-ink)',
    contacts: 'bg-(--status-neutral-bg) text-(--status-neutral-ink)',
    opportunities: 'bg-(--status-info-bg) text-(--status-info-ink)',
    customers: 'bg-(--status-success-bg) text-(--status-success-ink)',
    organizations: 'bg-(--status-neutral-bg) text-(--status-neutral-ink)',
};

type PaletteProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Global ⌘K palette. Results come from `GET /search`, which applies each module's own
 * visibility rule, so anything listed here is a record the person may actually open.
 */
export default function CommandPalette({ open, onOpenChange }: PaletteProps) {
    const [query, setQuery] = useState('');
    const [groups, setGroups] = useState<PaletteGroup[]>([]);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);
    const debounced = useDebouncedValue(query, DEBOUNCE_MS);

    const results = useMemo(() => groups.flatMap((group) => group.items.map((item) => ({ group, item }))), [groups]);

    useEffect(() => {
        if (!open) {
            setQuery('');
            setGroups([]);
            setActive(0);
            setFailed(false);
            setLoading(false);
        }
    }, [open]);

    useEffect(() => {
        setActive(0);
    }, [results]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const term = debounced.trim();

        if (term.length < MIN_LENGTH) {
            setGroups([]);
            setFailed(false);
            setLoading(false);

            return;
        }

        const controller = new AbortController();
        setLoading(true);
        setFailed(false);

        fetch(`/search?q=${encodeURIComponent(term)}`, { signal: controller.signal, headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('search failed'))))
            .then((data: { groups?: PaletteGroup[] }) => {
                setGroups(Array.isArray(data.groups) ? data.groups : []);
                setLoading(false);
            })
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }
                setGroups([]);
                setFailed(true);
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, debounced]);

    useEffect(() => {
        if (!open) {
            return;
        }
        inputRef.current?.focus();
        document.getElementById(`palette-option-${active}`)?.scrollIntoView({ block: 'nearest' });
    }, [open, active]);

    const openRecord = (url: string) => {
        onOpenChange(false);
        router.visit(url);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((index) => (results.length === 0 ? 0 : (index + 1) % results.length));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => (results.length === 0 ? 0 : (index - 1 + results.length) % results.length));
        } else if (event.key === 'Enter') {
            const hit = results[active];
            if (hit) {
                event.preventDefault();
                openRecord(hit.item.url);
            }
        }
    };

    const term = query.trim();
    const showHint = term.length < MIN_LENGTH;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="top-[12%] left-1/2 translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl [&>button:last-child]:hidden">
                <DialogTitle className="sr-only">Quick search</DialogTitle>
                <DialogDescription className="sr-only">
                    Search people, projects, tasks, tickets and CRM records you have access to.
                </DialogDescription>

                <div className="flex items-center gap-3 border-b border-border bg-card px-4 py-3.5">
                    <Search className="size-4 shrink-0 text-(--ait-10-cobalt)" aria-hidden />
                    <Input
                        ref={inputRef}
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={onKeyDown}
                        placeholder="Search people, projects, tickets, CRM…"
                        role="combobox"
                        aria-expanded={results.length > 0}
                        aria-controls="palette-results"
                        aria-activedescendant={results.length > 0 ? `palette-option-${active}` : undefined}
                        aria-autocomplete="list"
                        aria-label="Quick search"
                        autoComplete="off"
                        spellCheck={false}
                        className="h-auto border-0 bg-transparent px-0 py-0 shadow-none focus-visible:ring-0 focus-visible:border-0"
                    />
                    <kbd className="hidden shrink-0 rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground sm:inline-flex">
                        ESC
                    </kbd>
                </div>

                <div id="palette-results" role="listbox" aria-label="Search results" className="max-h-[52vh] overflow-y-auto bg-(--ait-tint-well) py-2">
                    {showHint && (
                        <p className="px-4 py-6 text-center text-sm text-muted-foreground">
                            Type at least {MIN_LENGTH} characters to search across the modules you can access.
                        </p>
                    )}

                    {!showHint && failed && (
                        <p className="px-4 py-6 text-center text-sm text-muted-foreground">Search is unavailable right now. Try again shortly.</p>
                    )}

                    {!showHint && !failed && !loading && results.length === 0 && (
                        <p className="px-4 py-6 text-center text-sm text-muted-foreground">No matches for “{term}”.</p>
                    )}

                    {!showHint && loading && results.length === 0 && (
                        <p className="px-4 py-6 text-center text-sm text-muted-foreground">Searching…</p>
                    )}

                    {groups.map((group) => {
                        const Icon = GROUP_ICON[group.key] ?? Search;
                        const tone = GROUP_TONE[group.key] ?? 'bg-muted text-muted-foreground';
                        const offset = results.findIndex((entry) => entry.group.key === group.key);

                        return (
                            <div key={group.key} className="pb-1">
                                <p className="px-4 pt-2 pb-1.5 text-[11px] font-bold tracking-wide text-muted-foreground uppercase">{group.label}</p>
                                {group.items.map((item, index) => {
                                    const flatIndex = offset + index;
                                    const isActive = flatIndex === active;

                                    return (
                                        <button
                                            key={`${group.key}-${item.id}`}
                                            id={`palette-option-${flatIndex}`}
                                            type="button"
                                            role="option"
                                            aria-selected={isActive}
                                            onClick={() => openRecord(item.url)}
                                            onMouseMove={() => setActive(flatIndex)}
                                            className={cn(
                                                'flex w-full items-center gap-3 px-4 py-2.5 text-left transition-colors outline-none',
                                                isActive ? 'bg-secondary shadow-[inset_3px_0_0_0_var(--ait-10-cobalt)]' : 'hover:bg-secondary/60',
                                            )}
                                        >
                                            <span className={cn('grid size-7 shrink-0 place-items-center rounded-lg', tone)} aria-hidden>
                                                <Icon className="size-3.5" />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold text-foreground">{item.title}</span>
                                                {item.subtitle && <span className="block truncate text-xs text-muted-foreground">{item.subtitle}</span>}
                                            </span>
                                            <span className="shrink-0 text-[11px] font-medium text-muted-foreground">↵</span>
                                        </button>
                                    );
                                })}
                            </div>
                        );
                    })}
                </div>

                <div className="flex items-center gap-4 border-t border-border bg-card px-4 py-2.5 text-[11px] font-medium text-muted-foreground">
                    <span>
                        <kbd className="font-bold">↑</kbd> <kbd className="font-bold">↓</kbd> navigate
                    </span>
                    <span>
                        <kbd className="font-bold">↵</kbd> open
                    </span>
                    <span className="ml-auto">Only records you can access are listed.</span>
                </div>
            </DialogContent>
        </Dialog>
    );
}
