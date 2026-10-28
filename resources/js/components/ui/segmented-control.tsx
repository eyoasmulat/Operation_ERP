import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type Props = {
    /** Used for the group's accessible name; individual buttons are the options. */
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: Option[];
    className?: string;
};

/** A row of equal-width choice buttons (one stays selected), e.g. attendance status or Employee / Unit. */
export default function SegmentedControl({ label, value, onChange, options, className }: Props) {
    return (
        <div role="radiogroup" aria-label={label} className={cn('grid gap-2', className)} style={{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }}>
            {options.map((option) => {
                const selected = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'h-11 rounded-lg border px-3 text-sm font-semibold transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
                            selected ? 'border-primary bg-secondary text-primary' : 'border-input bg-card text-foreground hover:bg-secondary/60',
                        )}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
