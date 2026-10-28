import { CalendarDays } from 'lucide-react';
import { useRef } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    /** date -> YYYY-MM-DD, datetime-local -> YYYY-MM-DDTHH:mm, month -> YYYY-MM */
    type: 'date' | 'datetime-local' | 'month';
    value: string;
    onChange: (value: string) => void;
    /** Text shown for the current value, e.g. "26 Oct 2026, 08:30". */
    display: string;
    placeholder?: string;
    max?: string;
    invalid?: boolean;
    className?: string;
    /** 'chip' is the compact filter-pill look used above tables. */
    look?: 'field' | 'chip';
};

/**
 * Shows a date the way people read it ("26 Oct 2026") and still uses the browser's own picker.
 * The real <input> sits invisibly on top, so clicking, tabbing and typing all keep working.
 */
export default function DateTimeField({ id, type, value, onChange, display, placeholder = 'Pick a date', max, invalid = false, className, look = 'field' }: Props) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <div
            className={cn(
                'relative flex items-center justify-between gap-3 border bg-card text-sm text-foreground transition focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/20',
                look === 'field' ? 'h-11 rounded-lg px-3.5' : 'h-10 rounded-lg px-3.5 font-semibold',
                invalid ? 'border-destructive' : 'border-input',
                className,
            )}
        >
            <span className={cn('truncate', value === '' && 'text-muted-foreground')}>{value === '' ? placeholder : display}</span>
            {look === 'field' && <CalendarDays aria-hidden className="size-4 shrink-0 text-foreground/80" />}
            <input
                ref={input}
                id={id}
                type={type}
                value={value}
                max={max}
                aria-invalid={invalid || undefined}
                onChange={(event) => onChange(event.target.value)}
                onClick={() => input.current?.showPicker?.()}
                className="absolute inset-0 size-full cursor-pointer opacity-0"
            />
        </div>
    );
}
