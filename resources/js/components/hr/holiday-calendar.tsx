import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Button } from '@/components/shadcn/button';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/shadcn/popover';
import { cn } from '@/lib/utils';

export type Holiday = { id: number; date: string; name: string };

type Props = {
    holidays: Holiday[];
    /** Weekday numbers (1 = Monday ... 7 = Sunday) that are normal working days. */
    workingDays?: number[];
    /** Year the table is showing; the calendar jumps to it when it changes. */
    year: number;
    onRemove?: (holiday: Holiday) => void;
};

const pad = (value: number) => String(value).padStart(2, '0');
const iso = (year: number, month: number, day: number) => `${year}-${pad(month + 1)}-${pad(day)}`;
const parse = (date: string) => new Date(`${date}T00:00:00`);
const isoWeekday = (date: Date) => (date.getDay() === 0 ? 7 : date.getDay());

/** A small month calendar for company holidays. Holiday dates are filled; hovering or focusing one shows its details. */
export default function HolidayCalendar({ holidays, workingDays = [1, 2, 3, 4, 5], year, onRemove }: Props) {
    const [cursor, setCursor] = useState(() => {
        const now = new Date();
        return new Date(year, now.getMonth(), 1);
    });

    useEffect(() => {
        setCursor((current) => (current.getFullYear() === year ? current : new Date(year, current.getMonth(), 1)));
    }, [year]);

    const byDate = useMemo(() => new Map(holidays.map((holiday) => [holiday.date, holiday])), [holidays]);

    const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
    const last = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
    const cells: (number | null)[] = [...Array(first.getDay()).fill(null)];

    for (let day = 1; day <= last.getDate(); day++) {
        cells.push(day);
    }

    const shift = (by: number) => setCursor(new Date(cursor.getFullYear(), cursor.getMonth() + by, 1));

    return (
        <section aria-label="Holiday calendar" className="rounded-2xl border border-border bg-card p-7">
            <div className="flex items-center justify-between">
                <h2 className="text-xl font-bold tracking-tight">{cursor.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })}</h2>
                <div className="flex gap-1">
                    <Button type="button" variant="ghost" size="icon" className="size-8" aria-label="Previous month" onClick={() => shift(-1)}>
                        <ChevronLeft />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className="size-8" aria-label="Next month" onClick={() => shift(1)}>
                        <ChevronRight />
                    </Button>
                </div>
            </div>

            <div className="mt-5 grid grid-cols-7 text-center text-sm font-semibold text-muted-foreground">
                {['S', 'M', 'T', 'W', 'T', 'F', 'S'].map((letter, index) => (
                    <span key={index} className="py-1.5">
                        {letter}
                    </span>
                ))}
            </div>

            <div className="grid grid-cols-7 gap-y-2">
                {cells.map((day, index) => {
                    if (day === null) {
                        return <span key={`blank-${index}`} />;
                    }

                    const key = iso(cursor.getFullYear(), cursor.getMonth(), day);
                    const holiday = byDate.get(key);

                    if (!holiday) {
                        return (
                            <span key={key} className="mx-auto grid size-11 place-items-center text-[15px] font-medium text-foreground">
                                {day}
                            </span>
                        );
                    }

                    const date = parse(key);
                    const weekend = !workingDays.includes(isoWeekday(date));

                    return (
                        <HoverCard key={key}>
                            <HoverCardTrigger asChild>
                                <button
                                    type="button"
                                    aria-label={`${holiday.name}, ${date.toLocaleDateString('en-GB', { day: 'numeric', month: 'long' })}`}
                                    className={cn(
                                        'mx-auto grid size-11 place-items-center rounded-full bg-primary text-[15px] font-bold text-primary-foreground transition',
                                        'hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                                    )}
                                >
                                    {day}
                                </button>
                            </HoverCardTrigger>
                            <HoverCardContent className="w-80 p-5">
                                <div className="flex items-center gap-3">
                                    <div className="inline-flex w-11 shrink-0 flex-col items-center rounded-lg border border-border bg-card px-1 py-1 text-center leading-none">
                                        <span className="text-[10px] font-bold tracking-wide text-primary uppercase">{date.toLocaleDateString('en-GB', { month: 'short' })}</span>
                                        <span className="mt-0.5 text-base font-bold text-primary">{day}</span>
                                    </div>
                                    <div className="min-w-0">
                                        <p className="truncate text-lg leading-tight font-bold">{holiday.name}</p>
                                        <p className="text-sm text-muted-foreground">{date.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}</p>
                                    </div>
                                </div>
                                <p className="mt-3 text-center text-sm text-muted-foreground">
                                    {weekend ? 'Falls on a weekend, so no working days are affected.' : 'Working-day leave skips this date.'}
                                </p>
                                {onRemove && (
                                    <button type="button" onClick={() => onRemove(holiday)} className="mx-auto mt-2 block text-sm font-semibold text-red-700 hover:underline">
                                        Remove holiday
                                    </button>
                                )}
                            </HoverCardContent>
                        </HoverCard>
                    );
                })}
            </div>

            <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-muted-foreground">
                <span className="inline-flex items-center gap-1.5">
                    <span aria-hidden className="size-2 rounded-full bg-primary" /> Company holiday
                </span>
                <span>Hover or focus a date for details</span>
            </div>
        </section>
    );
}
