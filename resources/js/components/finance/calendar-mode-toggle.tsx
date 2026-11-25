import { Calendar } from 'lucide-react';
import { type CalendarMode, useCalendarMode } from '../../lib/ethiopian-calendar';

const OPTIONS: Array<{ value: CalendarMode; label: string; title: string }> = [
    { value: 'ethiopian', label: 'EC', title: 'Ethiopian Calendar' },
    { value: 'dual', label: 'Both', title: 'Show both Gregorian and Ethiopian dates' },
    { value: 'gregorian', label: 'GC', title: 'Gregorian Calendar' },
];

export default function CalendarModeToggle() {
    const [mode, setMode] = useCalendarMode();

    return (
        <div
            className="inline-flex h-9 items-center gap-0.5 rounded-lg border border-input bg-card p-0.5 text-xs shadow-xs"
            role="group"
            aria-label="Calendar display mode"
        >
            <span className="px-1.5 text-muted-foreground" aria-hidden="true">
                <Calendar className="size-3.5" />
            </span>
            {OPTIONS.map((opt) => (
                <button
                    key={opt.value}
                    type="button"
                    title={opt.title}
                    onClick={() => setMode(opt.value)}
                    className={`rounded-md px-2 py-1 text-[11px] font-semibold transition-colors ${
                        mode === opt.value
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    {opt.label}
                </button>
            ))}
        </div>
    );
}
