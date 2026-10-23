import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';

const pad = (value: number) => String(value).padStart(2, '0');
export const isoDate = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

/** A small month calendar for picking one day. Values are 'YYYY-MM-DD' strings (no time zones involved). */
export default function MiniCalendar({ value, onChange }: { value: string; onChange: (iso: string) => void }) {
    const selected = value ? new Date(`${value}T00:00:00`) : new Date();
    const [cursor, setCursor] = useState(new Date(selected.getFullYear(), selected.getMonth(), 1));

    const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
    const last = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
    const days: (Date | null)[] = [...Array(first.getDay()).fill(null)];

    for (let day = 1; day <= last.getDate(); day++) {
        days.push(new Date(cursor.getFullYear(), cursor.getMonth(), day));
    }

    const today = isoDate(new Date());

    return (
        <div>
            <div className="mb-3 flex items-center justify-between">
                <span className="text-base font-bold tracking-tight">{cursor.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}</span>
                <div className="flex gap-1">
                    <Button type="button" variant="outline" size="icon" className="size-8" aria-label="Previous month" onClick={() => setCursor(new Date(cursor.getFullYear(), cursor.getMonth() - 1, 1))}>
                        <ChevronLeft />
                    </Button>
                    <Button type="button" variant="outline" size="icon" className="size-8" aria-label="Next month" onClick={() => setCursor(new Date(cursor.getFullYear(), cursor.getMonth() + 1, 1))}>
                        <ChevronRight />
                    </Button>
                </div>
            </div>

            <div className="grid grid-cols-7 text-center text-xs font-semibold text-muted-foreground">
                {['S', 'M', 'T', 'W', 'T', 'F', 'S'].map((day, index) => (
                    <span key={index} className="py-1.5">
                        {day}
                    </span>
                ))}
            </div>

            <div className="grid grid-cols-7 gap-y-1">
                {days.map((day, index) =>
                    day === null ? (
                        <span key={`blank-${index}`} />
                    ) : (
                        <button
                            key={isoDate(day)}
                            type="button"
                            onClick={() => onChange(isoDate(day))}
                            aria-pressed={isoDate(day) === value}
                            className={cn(
                                'mx-auto grid size-9 place-items-center rounded-full text-sm font-semibold transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                                isoDate(day) === value
                                    ? 'bg-primary text-primary-foreground'
                                    : isoDate(day) === today
                                      ? 'text-primary ring-1 ring-primary hover:bg-secondary'
                                      : 'hover:bg-secondary',
                            )}
                        >
                            {day.getDate()}
                        </button>
                    ),
                )}
            </div>
        </div>
    );
}
