import { Checkbox } from '@/components/shadcn/checkbox';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { cn } from '@/lib/utils';

const ALL = '__all__';

export type FilterOption = { value: string; label: string };

/** A compact "Label: All" dropdown for list filters. An empty string means "no filter". */
export function FilterSelect({
    label,
    value,
    onChange,
    options,
    className = 'w-auto min-w-40',
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: FilterOption[];
    className?: string;
}) {
    return (
        <Select value={value || ALL} onValueChange={(next) => onChange(next === ALL ? '' : next)}>
            {/* Recessed tint well: inside the white filter panel this keeps the field
                from reading as page background, and the blue border keeps it seen. */}
            <SelectTrigger size="sm" aria-label={label} className={cn('bg-(--ait-card-header-well)', className)}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{label}: All</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export function FilterCheck({ id, label, checked, onChange }: { id: string; label: string; checked: boolean; onChange: (checked: boolean) => void }) {
    return (
        <div className="flex items-center gap-2">
            <Checkbox id={id} checked={checked} onCheckedChange={(next) => onChange(next === true)} />
            <Label htmlFor={id} className="mb-0 font-medium">
                {label}
            </Label>
        </div>
    );
}

export const recordOptions = (record: Record<string, string>): FilterOption[] => Object.entries(record).map(([value, label]) => ({ value, label }));
