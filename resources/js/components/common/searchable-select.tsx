import { useState, useRef, useEffect, useMemo, type KeyboardEvent } from 'react';
import { ChevronDown, Search, X, Check, Plus } from 'lucide-react';
import { Popover as PopoverPrimitive } from 'radix-ui';

export type SearchableOption = {
    value: string;
    label: string;
    sublabel?: string | null;
    unit_ids?: number[];
};

type SearchableSelectProps = {
    id?: string;
    options: SearchableOption[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    disabled?: boolean;
    hasError?: boolean;
    clearable?: boolean;
    className?: string;
    triggerClassName?: string;
    hideSublabelInTrigger?: boolean;
    align?: 'start' | 'center' | 'end';
    icon?: React.ReactNode;
    onSearchChange?: (query: string) => void;
    loading?: boolean;
    footerAction?: {
        label: string;
        onClick: (searchQuery: string) => void;
        icon?: React.ReactNode;
    };
};

type SearchableMultiSelectProps = {
    id?: string;
    options: SearchableOption[];
    value: string[];
    onChange: (value: string[]) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    disabled?: boolean;
    hasError?: boolean;
    clearable?: boolean;
    className?: string;
    triggerClassName?: string;
    align?: 'start' | 'center' | 'end';
    onOpenChange?: (open: boolean) => void;
};

export function SearchableSelect({
    id,
    options,
    value,
    onChange,
    placeholder = 'Select…',
    searchPlaceholder = 'Search…',
    emptyText = 'No matches found',
    disabled = false,
    hasError = false,
    clearable = false,
    className = '',
    triggerClassName = '',
    hideSublabelInTrigger = false,
    align = 'start',
    icon,
    onSearchChange,
    loading = false,
    footerAction,
}: SearchableSelectProps) {
    const [isOpen, setIsOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [highlightedIndex, setHighlightedIndex] = useState(0);

    const searchInputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement>(null);

    const updateSearchQuery = (next: string) => {
        setSearchQuery(next);
        onSearchChange?.(next);
    };

    // Selected option
    const selectedOption = useMemo(
        () => options.find((opt) => opt.value === value) || null,
        [options, value]
    );

    // Filtered options based on search query (skip local filter when parent drives async search)
    const filteredOptions = useMemo(() => {
        if (onSearchChange) {
            return options;
        }
        const query = searchQuery.trim().toLowerCase();
        if (!query) {
            return options;
        }
        return options.filter(
            (opt) =>
                opt.label.toLowerCase().includes(query) ||
                (opt.sublabel && opt.sublabel.toLowerCase().includes(query))
        );
    }, [options, searchQuery, onSearchChange]);

    // Reset highlight when filtered list changes
    useEffect(() => {
        setHighlightedIndex(0);
    }, [filteredOptions]);

    // Focus input on dropdown open
    useEffect(() => {
        if (isOpen) {
            setTimeout(() => {
                searchInputRef.current?.focus();
            }, 30);
        } else {
            setSearchQuery('');
            onSearchChange?.('');
        }
    }, [isOpen]);

    // Scroll highlighted option into view
    useEffect(() => {
        if (isOpen && listRef.current) {
            const highlightedElement = listRef.current.children[highlightedIndex] as HTMLElement;
            if (highlightedElement) {
                highlightedElement.scrollIntoView({ block: 'nearest' });
            }
        }
    }, [highlightedIndex, isOpen]);

    function handleSelect(val: string) {
        onChange(val);
        setIsOpen(false);
    }

    function handleClear(e: React.MouseEvent) {
        e.stopPropagation();
        onChange('');
        setIsOpen(false);
    }

    function handleKeyDown(e: KeyboardEvent<HTMLDivElement>) {
        if (disabled) return;

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                if (!isOpen) {
                    setIsOpen(true);
                } else {
                    setHighlightedIndex((prev) =>
                        prev < filteredOptions.length - 1 ? prev + 1 : prev
                    );
                }
                break;
            case 'ArrowUp':
                e.preventDefault();
                if (isOpen) {
                    setHighlightedIndex((prev) => (prev > 0 ? prev - 1 : 0));
                }
                break;
            case 'Enter':
                e.preventDefault();
                if (isOpen && filteredOptions[highlightedIndex]) {
                    handleSelect(filteredOptions[highlightedIndex].value);
                } else if (!isOpen) {
                    setIsOpen(true);
                }
                break;
            case 'Escape':
                e.preventDefault();
                setIsOpen(false);
                break;
            case 'Tab':
                setIsOpen(false);
                break;
        }
    }

    return (
        <PopoverPrimitive.Root open={isOpen} onOpenChange={setIsOpen}>
            <div
                className={`relative w-full ${className}`}
                onKeyDown={handleKeyDown}
            >
                {/* Hidden native input for forms that check FormData by ID */}
                {id && <input type="hidden" id={id} name={id} value={value} />}

                {/* Trigger Button */}
                <PopoverPrimitive.Trigger asChild>
                    <button
                        type="button"
                        disabled={disabled}
                        aria-haspopup="listbox"
                        aria-expanded={isOpen}
                        className={`flex h-10 w-full items-center justify-between rounded-xl border bg-card px-3.5 text-sm shadow-2xs transition-all focus:outline-none focus:ring-3 focus:ring-primary/15 disabled:cursor-not-allowed disabled:opacity-50 ${
                            hasError
                                ? 'border-destructive focus:ring-destructive/20'
                                : 'border-input hover:border-primary/40 focus:border-primary'
                        } ${triggerClassName}`}
                    >
                        <div className="flex items-center gap-2 truncate text-left">
                            {icon}
                            {selectedOption ? (
                                <>
                                    <span className="truncate font-medium text-foreground">
                                        {selectedOption.label}
                                    </span>
                                    {selectedOption.sublabel && !hideSublabelInTrigger && (
                                        <span className="truncate text-xs text-muted-foreground">
                                            ({selectedOption.sublabel})
                                        </span>
                                    )}
                                </>
                            ) : (
                                <span className="truncate text-muted-foreground">{placeholder}</span>
                            )}
                        </div>

                        <div className="flex items-center gap-1 pl-2 text-muted-foreground">
                            {clearable && value && !disabled && (
                                <span
                                    role="button"
                                    tabIndex={0}
                                    onClick={handleClear}
                                    className="rounded-xs p-0.5 hover:bg-muted hover:text-foreground"
                                    title="Clear selection"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </span>
                            )}
                            <ChevronDown className={`h-4 w-4 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
                        </div>
                    </button>
                </PopoverPrimitive.Trigger>

                {/* Dropdown Popover via Portal - stable height, scrollable, and never hidden by parent div */}
                <PopoverPrimitive.Portal>
                    <PopoverPrimitive.Content
                        side="bottom"
                        align={align}
                        sideOffset={4}
                        avoidCollisions={false}
                        className={`z-[9999] flex flex-col ${footerAction ? 'h-72' : 'h-60'} max-h-72 w-[var(--radix-popover-trigger-width)] min-w-[220px] max-w-[calc(100vw-2rem)] rounded-xl border border-border bg-popover text-popover-foreground shadow-2xl outline-none data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0`}
                        onOpenAutoFocus={(e) => {
                            e.preventDefault();
                            searchInputRef.current?.focus();
                        }}
                        onKeyDown={handleKeyDown}
                    >
                        {/* Search Field */}
                        <div className="shrink-0 flex items-center border-b border-border bg-popover px-2.5 py-1.5">
                            <Search className="mr-2 h-4 w-4 shrink-0 text-muted-foreground" />
                            <input
                                ref={searchInputRef}
                                type="text"
                                value={searchQuery}
                                onChange={(e) => updateSearchQuery(e.target.value)}
                                placeholder={searchPlaceholder}
                                className="h-7 w-full bg-transparent text-sm placeholder:text-muted-foreground focus:outline-none"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => updateSearchQuery('')}
                                    className="rounded-xs p-0.5 text-muted-foreground hover:text-foreground"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>

                        {/* Options List */}
                        <ul
                            ref={listRef}
                            role="listbox"
                            className="flex-1 min-h-0 overflow-y-auto p-1 text-sm focus:outline-none"
                        >
                            {loading ? (
                                <li className="py-4 text-center text-xs text-muted-foreground">
                                    Loading…
                                </li>
                            ) : filteredOptions.length === 0 ? (
                                <li className="py-4 text-center text-xs text-muted-foreground">
                                    {emptyText}
                                </li>
                            ) : (
                                filteredOptions.map((opt, index) => {
                                    const isSelected = opt.value === value;
                                    const isHighlighted = index === highlightedIndex;

                                    return (
                                        <li
                                            key={opt.value}
                                            role="option"
                                            aria-selected={isSelected}
                                            onMouseDown={(e) => {
                                                e.preventDefault();
                                            }}
                                            onClick={() => handleSelect(opt.value)}
                                            onMouseEnter={() => setHighlightedIndex(index)}
                                            className={`flex cursor-pointer items-center justify-between rounded-sm px-2.5 py-1.5 transition-colors ${
                                                isHighlighted
                                                    ? 'bg-accent text-accent-foreground'
                                                    : 'text-foreground'
                                            } ${isSelected ? 'font-medium' : ''}`}
                                        >
                                            <div className="flex flex-col truncate pr-2">
                                                <span className="truncate">{opt.label}</span>
                                                {opt.sublabel && (
                                                    <span className="truncate text-xs text-muted-foreground">
                                                        {opt.sublabel}
                                                    </span>
                                                )}
                                            </div>
                                            {isSelected && (
                                                <Check className="h-4 w-4 shrink-0 text-primary" />
                                            )}
                                        </li>
                                    );
                                })
                            )}
                        </ul>

                        {footerAction && (
                            <div className="shrink-0 border-t border-border bg-muted/30 p-1.5">
                                <button
                                    type="button"
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                    }}
                                    onClick={() => {
                                        const currentQuery = searchQuery.trim();
                                        setIsOpen(false);
                                        footerAction.onClick(currentQuery);
                                    }}
                                    className="flex w-full items-center gap-2 rounded-md px-2.5 py-1.5 text-left text-xs font-semibold text-primary transition-colors hover:bg-primary/10 focus:bg-primary/10 focus:outline-none"
                                >
                                    {footerAction.icon ?? <Plus className="h-3.5 w-3.5 shrink-0" />}
                                    <span className="truncate">
                                        {searchQuery.trim()
                                            ? `${footerAction.label} "${searchQuery.trim()}"`
                                            : footerAction.label}
                                    </span>
                                </button>
                            </div>
                        )}
                    </PopoverPrimitive.Content>
                </PopoverPrimitive.Portal>
            </div>
        </PopoverPrimitive.Root>
    );
}

/** Searchable dropdown for picking several options (multi-select variant of SearchableSelect). */
export function SearchableMultiSelect({
    id,
    options,
    value,
    onChange,
    placeholder = 'Select…',
    searchPlaceholder = 'Search…',
    emptyText = 'No matches found',
    disabled = false,
    hasError = false,
    clearable = true,
    className = '',
    triggerClassName = '',
    align = 'start',
    onOpenChange,
}: SearchableMultiSelectProps) {
    const [isOpen, setIsOpen] = useState(false);

    useEffect(() => {
        onOpenChange?.(isOpen);
    }, [isOpen, onOpenChange]);

    const [searchQuery, setSearchQuery] = useState('');
    const [highlightedIndex, setHighlightedIndex] = useState(0);

    const searchInputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement>(null);

    const selectedSet = useMemo(() => new Set(value), [value]);

    const selectedOptions = useMemo(
        () => value.map((val) => options.find((opt) => opt.value === val)).filter((opt): opt is SearchableOption => Boolean(opt)),
        [options, value]
    );

    // Filtered options based on search query
    const filteredOptions = useMemo(() => {
        const query = searchQuery.trim().toLowerCase();
        if (!query) {
            return options;
        }
        return options.filter(
            (opt) =>
                opt.label.toLowerCase().includes(query) ||
                (opt.sublabel && opt.sublabel.toLowerCase().includes(query))
        );
    }, [options, searchQuery]);

    // Reset highlight when filtered list changes
    useEffect(() => {
        setHighlightedIndex(0);
    }, [filteredOptions]);

    // Focus input on dropdown open
    useEffect(() => {
        if (isOpen) {
            setTimeout(() => {
                searchInputRef.current?.focus();
            }, 30);
        } else {
            setSearchQuery('');
        }
    }, [isOpen]);

    // Scroll highlighted option into view
    useEffect(() => {
        if (isOpen && listRef.current) {
            const highlightedElement = listRef.current.children[highlightedIndex] as HTMLElement;
            if (highlightedElement) {
                highlightedElement.scrollIntoView({ block: 'nearest' });
            }
        }
    }, [highlightedIndex, isOpen]);

    function toggleValue(val: string) {
        if (disabled) {
            return;
        }
        onChange(selectedSet.has(val) ? value.filter((item) => item !== val) : [...value, val]);
    }

    function handleClear(e: React.MouseEvent) {
        e.stopPropagation();
        onChange([]);
        setIsOpen(false);
    }

    function handleKeyDown(e: KeyboardEvent<HTMLDivElement>) {
        if (disabled) return;

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                if (!isOpen) {
                    setIsOpen(true);
                } else {
                    setHighlightedIndex((prev) =>
                        prev < filteredOptions.length - 1 ? prev + 1 : prev
                    );
                }
                break;
            case 'ArrowUp':
                e.preventDefault();
                if (isOpen) {
                    setHighlightedIndex((prev) => (prev > 0 ? prev - 1 : 0));
                }
                break;
            case 'Enter':
                e.preventDefault();
                if (isOpen && filteredOptions[highlightedIndex]) {
                    // Multi-select keeps the dropdown open so more options can be picked
                    toggleValue(filteredOptions[highlightedIndex].value);
                } else if (!isOpen) {
                    setIsOpen(true);
                }
                break;
            case 'Escape':
                e.preventDefault();
                setIsOpen(false);
                break;
            case 'Tab':
                setIsOpen(false);
                break;
        }
    }

    const visibleChips = selectedOptions.slice(0, 3);
    const overflowCount = selectedOptions.length - visibleChips.length;

    return (
        <PopoverPrimitive.Root open={isOpen} onOpenChange={(open) => { setIsOpen(open); onOpenChange?.(open); }}>
            <div
                className={`relative w-full ${className}`}
                onKeyDown={handleKeyDown}
            >
                {/* Hidden native inputs for forms that check FormData by ID */}
                {id && value.map((val) => <input key={val} type="hidden" name={`${id}[]`} value={val} />)}

                {/* Trigger Button - Rock-solid stable h-10 */}
                <PopoverPrimitive.Trigger asChild>
                    <button
                        type="button"
                        disabled={disabled}
                        aria-haspopup="listbox"
                        aria-expanded={isOpen}
                        className={`flex h-10 w-full items-center justify-between gap-2 rounded-xl border bg-card px-3 text-sm shadow-2xs transition-all focus:outline-none focus:ring-3 focus:ring-primary/15 disabled:cursor-not-allowed disabled:opacity-50 ${
                            hasError
                                ? 'border-destructive focus:ring-destructive/20'
                                : 'border-input hover:border-primary/40 focus:border-primary'
                        } ${triggerClassName}`}
                    >
                        <div className="flex min-w-0 flex-1 items-center gap-1.5 overflow-hidden text-left">
                            {selectedOptions.length === 0 ? (
                                <span className="truncate text-muted-foreground">{placeholder}</span>
                            ) : selectedOptions.length === 1 ? (
                                <span className="inline-flex max-w-full items-center gap-1 truncate rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-foreground">
                                    <span className="truncate">{selectedOptions[0].label}</span>
                                    {!disabled && (
                                        <span
                                            role="button"
                                            tabIndex={0}
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                toggleValue(selectedOptions[0].value);
                                            }}
                                            className="rounded-xs p-0.5 text-muted-foreground hover:text-foreground"
                                            title="Remove"
                                        >
                                            <X className="h-3 w-3" />
                                        </span>
                                    )}
                                </span>
                            ) : (
                                <div className="flex items-center gap-1.5 truncate">
                                    <span className="inline-flex max-w-[180px] items-center gap-1 truncate rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-foreground">
                                        <span className="truncate">{selectedOptions[0].label}</span>
                                    </span>
                                    <span className="inline-flex shrink-0 items-center rounded-md bg-primary/10 px-2 py-0.5 text-xs font-bold text-primary">
                                        +{selectedOptions.length - 1} more
                                    </span>
                                </div>
                            )}
                        </div>

                        <div className="flex shrink-0 items-center gap-1 pl-1 text-muted-foreground">
                            {clearable && value.length > 0 && !disabled && (
                                <span
                                    role="button"
                                    tabIndex={0}
                                    onClick={handleClear}
                                    className="rounded-xs p-0.5 hover:bg-muted hover:text-foreground"
                                    title="Clear selection"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </span>
                            )}
                            <ChevronDown className={`h-4 w-4 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
                        </div>
                    </button>
                </PopoverPrimitive.Trigger>

                {/* Selected Chips Tray - displayed neatly below without destabilizing input height */}
                {selectedOptions.length > 1 && (
                    <div className="flex flex-wrap items-center gap-1.5 pt-2">
                        {selectedOptions.map((opt) => (
                            <span
                                key={opt.value}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground shadow-2xs animate-in fade-in-50"
                            >
                                <span className="truncate max-w-[200px]">{opt.label}</span>
                                {!disabled && (
                                    <button
                                        type="button"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            toggleValue(opt.value);
                                        }}
                                        className="rounded-xs p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                        title="Remove member"
                                    >
                                        <X className="h-3 w-3" />
                                    </button>
                                )}
                            </span>
                        ))}
                        {!disabled && (
                            <button
                                type="button"
                                onClick={handleClear}
                                className="px-1 text-[11px] font-semibold text-muted-foreground hover:text-destructive transition-colors"
                            >
                                Clear all
                            </button>
                        )}
                    </div>
                )}

                {/* Dropdown Popover via Portal */}
                <PopoverPrimitive.Portal>
                    <PopoverPrimitive.Content
                        side="bottom"
                        align={align}
                        sideOffset={4}
                        avoidCollisions={false}
                        className="z-[9999] flex flex-col h-60 max-h-72 w-[var(--radix-popover-trigger-width)] min-w-[220px] max-w-[calc(100vw-2rem)] rounded-xl border border-border bg-popover text-popover-foreground shadow-2xl outline-none data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0"
                        onOpenAutoFocus={(e) => {
                            e.preventDefault();
                            searchInputRef.current?.focus();
                        }}
                        onKeyDown={handleKeyDown}
                    >
                        {/* Search Field */}
                        <div className="shrink-0 flex items-center border-b border-border bg-popover px-2.5 py-1.5">
                            <Search className="mr-2 h-4 w-4 shrink-0 text-muted-foreground" />
                            <input
                                ref={searchInputRef}
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder={searchPlaceholder}
                                className="h-7 w-full bg-transparent text-sm placeholder:text-muted-foreground focus:outline-none"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    className="rounded-xs p-0.5 text-muted-foreground hover:text-foreground"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>

                        {/* Options List */}
                        <ul
                            ref={listRef}
                            role="listbox"
                            aria-multiselectable="true"
                            className="flex-1 overflow-y-auto p-1 text-sm focus:outline-none"
                        >
                            {filteredOptions.length === 0 ? (
                                <li className="py-4 text-center text-xs text-muted-foreground">
                                    {emptyText}
                                </li>
                            ) : (
                                filteredOptions.map((opt, index) => {
                                    const isSelected = selectedSet.has(opt.value);
                                    const isHighlighted = index === highlightedIndex;

                                    return (
                                        <li
                                            key={opt.value}
                                            role="option"
                                            aria-selected={isSelected}
                                            onMouseDown={(e) => {
                                                e.preventDefault();
                                            }}
                                            onClick={() => toggleValue(opt.value)}
                                            onMouseEnter={() => setHighlightedIndex(index)}
                                            className={`flex cursor-pointer items-center justify-between rounded-sm px-2.5 py-1.5 transition-colors ${
                                                isHighlighted
                                                    ? 'bg-accent text-accent-foreground'
                                                    : 'text-foreground'
                                            } ${isSelected ? 'font-medium' : ''}`}
                                        >
                                            <div className="flex flex-col truncate pr-2">
                                                <span className="truncate">{opt.label}</span>
                                                {opt.sublabel && (
                                                    <span className="truncate text-xs text-muted-foreground">
                                                        {opt.sublabel}
                                                    </span>
                                                )}
                                            </div>
                                            <Check
                                                className={`h-4 w-4 shrink-0 ${isSelected ? 'text-primary' : 'text-transparent'}`}
                                            />
                                        </li>
                                    );
                                })
                            )}
                        </ul>
                    </PopoverPrimitive.Content>
                </PopoverPrimitive.Portal>
            </div>
        </PopoverPrimitive.Root>
    );
}
