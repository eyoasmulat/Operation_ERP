import type { ReactNode } from 'react';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

const NONE = '__none__';

export type SelectOption = { value: string; label: string };

/** Labelled form row with an optional hint and an error line, in the style of the Leave forms. */
export function FormRow({ label, htmlFor, error, hint, className, children }: { label: string; htmlFor: string; error?: string; hint?: string; className?: string; children: ReactNode }) {
    return (
        <div className={className}>
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {hint && !error && <p className="mt-1.5 text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="mt-1.5 text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

/** A dropdown that may be empty (value ''): Radix does not allow an empty item value, so it is mapped to a placeholder item. */
export function SelectBox({
    id,
    value,
    onChange,
    options,
    placeholder = 'Choose…',
    allowEmpty = false,
    disabled,
    invalid,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    options: SelectOption[];
    placeholder?: string;
    /** Adds an item at the top that clears the value (shown with the placeholder text). */
    allowEmpty?: boolean;
    disabled?: boolean;
    invalid?: boolean;
}) {
    return (
        <Select value={value === '' ? undefined : value} onValueChange={(next) => onChange(next === NONE ? '' : next)} disabled={disabled}>
            <SelectTrigger id={id} aria-invalid={invalid}>
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {allowEmpty && <SelectItem value={NONE}>{placeholder}</SelectItem>}
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
