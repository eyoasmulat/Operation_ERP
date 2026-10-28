import { useMemo, useState, type ChangeEvent } from 'react';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

export type Option = {
    value: string;
    label: string;
};

type OptionChecklistProps = {
    id: string;
    options: Option[];
    value: string[];
    onChange: (next: string[]) => void;
    disabled?: boolean;
    searchPlaceholder: string;
};

/** Searchable checkbox list for picking several options. */
export function OptionChecklist({
    id,
    options,
    value,
    onChange,
    disabled,
    searchPlaceholder,
}: OptionChecklistProps) {
    const [query, setQuery] = useState('');
    const selected = useMemo(() => new Set(value), [value]);
    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (!needle) {
            return options;
        }

        return options.filter((option) => option.label.toLowerCase().includes(needle));
    }, [options, query]);

    const toggle = (optionValue: string, checked: boolean) => {
        onChange(checked ? [...value, optionValue] : value.filter((id) => id !== optionValue));
    };

    const visibleIds = filtered.map((option) => option.value);
    const allVisibleSelected = visibleIds.length > 0 && visibleIds.every((id) => selected.has(id));

    const selectVisible = () => {
        const next = new Set(value);
        visibleIds.forEach((id) => next.add(id));
        onChange([...next]);
    };

    const clearVisible = () => {
        const hide = new Set(visibleIds);
        onChange(value.filter((id) => !hide.has(id)));
    };

    return (
        <div className="overflow-hidden rounded-lg border border-input bg-card">
            <div className="space-y-2 border-b border-border p-2.5">
                <Input
                    id={id}
                    type="search"
                    value={query}
                    onChange={(event: ChangeEvent<HTMLInputElement>) => setQuery(event.target.value)}
                    placeholder={searchPlaceholder}
                    disabled={disabled}
                    className="h-9"
                />
                <div className="flex items-center justify-between gap-2 px-0.5">
                    <p className="text-xs text-muted-foreground">
                        {value.length === 0 ? 'None selected' : `${value.length} selected`}
                        {query.trim() ? ` · ${filtered.length} shown` : ''}
                    </p>
                    <div className="flex gap-1">
                        <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" disabled={disabled || allVisibleSelected || filtered.length === 0} onClick={selectVisible}>
                            Select shown
                        </Button>
                        <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" disabled={disabled || value.length === 0} onClick={query.trim() ? clearVisible : () => onChange([])}>
                            Clear
                        </Button>
                    </div>
                </div>
            </div>
            <ul className="max-h-56 space-y-0.5 overflow-y-auto p-2" role="listbox" aria-multiselectable="true" aria-label="Options">
                {filtered.length === 0 ? (
                    <li className="px-2 py-6 text-center text-sm text-muted-foreground">No matches</li>
                ) : (
                    filtered.map((option) => {
                        const checked = selected.has(option.value);
                        const optionId = `${id}-${option.value}`;

                        return (
                            <li key={option.value} className="flex items-center gap-3 rounded-md px-2 py-2 hover:bg-muted/60">
                                <Checkbox id={optionId} checked={checked} onCheckedChange={(next) => toggle(option.value, next === true)} disabled={disabled} />
                                <Label htmlFor={optionId} className="mb-0 min-w-0 flex-1 cursor-pointer truncate font-normal">
                                    {option.label}
                                </Label>
                            </li>
                        );
                    })
                )}
            </ul>
        </div>
    );
}
