import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { CalendarDate, EthiopicCalendar, GregorianCalendar, getDayOfWeek, parseDate, toCalendar } from '@internationalized/date';
import { Calendar as CalendarIcon, ChevronLeft, ChevronRight, Lock, X } from 'lucide-react';
import {
    ETHIOPIAN_MONTHS_EN,
    formatEthiopianDate,
    formatFinanceDate,
    useCalendarMode,
} from '../../lib/ethiopian-calendar';
import { Popover, PopoverContent, PopoverTrigger } from '../shadcn/popover';

type ClosedPeriodRange = {
    name: string;
    starts_on: string;
    ends_on: string;
};

type FinanceDateInputProps = {
    id?: string;
    value: string;
    onChange: (isoDate: string) => void;
    placeholder?: string;
    disabled?: boolean;
    clearable?: boolean;
    blockClosedPeriods?: boolean;
    className?: string;
};

const ethiopicCal = new EthiopicCalendar();
const gregorianCal = new GregorianCalendar();

const GREGORIAN_MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

function todayIso(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function parseIsoSafe(iso: string): CalendarDate | null {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso.slice(0, 10))) {
        return null;
    }
    try {
        return parseDate(iso.slice(0, 10));
    } catch {
        return null;
    }
}

export default function FinanceDateInput({
    id,
    value,
    onChange,
    placeholder = 'Select date',
    disabled = false,
    clearable = false,
    blockClosedPeriods = false,
    className = '',
}: FinanceDateInputProps) {
    const pageProps = usePage<{ financeClosedPeriods?: ClosedPeriodRange[] }>().props;
    const closedPeriods = useMemo<ClosedPeriodRange[]>(
        () => (blockClosedPeriods ? (pageProps.financeClosedPeriods ?? []) : []),
        [blockClosedPeriods, pageProps.financeClosedPeriods],
    );

    const [globalMode] = useCalendarMode();
    const [open, setOpen] = useState(false);
    const [pickerCal, setPickerCal] = useState<'ethiopian' | 'gregorian'>(() =>
        globalMode === 'gregorian' ? 'gregorian' : 'ethiopian',
    );

    const todayGc = useMemo(() => parseDate(todayIso()), []);
    const selectedGc = useMemo(() => parseIsoSafe(value), [value]);

    // View cursor (year & month in whichever calendar is currently active in the popover)
    const [viewYear, setViewYear] = useState<number>(() => {
        const base = selectedGc ?? todayGc;
        return globalMode === 'gregorian' ? base.year : toCalendar(base, ethiopicCal).year;
    });
    const [viewMonth, setViewMonth] = useState<number>(() => {
        const base = selectedGc ?? todayGc;
        return globalMode === 'gregorian' ? base.month : toCalendar(base, ethiopicCal).month;
    });

    function syncViewToCalendar(cal: 'ethiopian' | 'gregorian', anchorGc: CalendarDate) {
        if (cal === 'ethiopian') {
            const ec = toCalendar(anchorGc, ethiopicCal);
            setViewYear(ec.year);
            setViewMonth(ec.month);
        } else {
            setViewYear(anchorGc.year);
            setViewMonth(anchorGc.month);
        }
    }

    function handleOpenChange(nextOpen: boolean) {
        if (nextOpen) {
            const nextCal = globalMode === 'gregorian' ? 'gregorian' : 'ethiopian';
            setPickerCal(nextCal);
            syncViewToCalendar(nextCal, selectedGc ?? todayGc);
        }
        setOpen(nextOpen);
    }

    function switchPickerCal(nextCal: 'ethiopian' | 'gregorian') {
        setPickerCal(nextCal);
        syncViewToCalendar(nextCal, selectedGc ?? todayGc);
    }

    const activeCalendar = pickerCal === 'ethiopian' ? ethiopicCal : gregorianCal;
    const monthsInYear = pickerCal === 'ethiopian' ? 13 : 12;

    const gridDays = useMemo(() => {
        const firstDay =
            pickerCal === 'ethiopian'
                ? new CalendarDate(ethiopicCal, 'AM', viewYear, viewMonth, 1)
                : new CalendarDate(gregorianCal, viewYear, viewMonth, 1);

        const totalDays = activeCalendar.getDaysInMonth(firstDay);
        // getDayOfWeek with 'en-US' returns 0 = Sunday .. 6 = Saturday
        const leadingBlanks = getDayOfWeek(firstDay, 'en-US');

        const cells: Array<{ day: number; iso: string } | null> = [];
        for (let i = 0; i < leadingBlanks; i++) {
            cells.push(null);
        }
        for (let day = 1; day <= totalDays; day++) {
            const cellDate =
                pickerCal === 'ethiopian'
                    ? new CalendarDate(ethiopicCal, 'AM', viewYear, viewMonth, day)
                    : new CalendarDate(gregorianCal, viewYear, viewMonth, day);
            const gc = toCalendar(cellDate, gregorianCal);
            cells.push({ day, iso: gc.toString() });
        }
        return cells;
    }, [pickerCal, activeCalendar, viewYear, viewMonth]);

    function goPrevMonth() {
        if (viewMonth <= 1) {
            setViewYear((y) => y - 1);
            setViewMonth(monthsInYear);
        } else {
            setViewMonth((m) => m - 1);
        }
    }

    function goNextMonth() {
        if (viewMonth >= monthsInYear) {
            setViewYear((y) => y + 1);
            setViewMonth(1);
        } else {
            setViewMonth((m) => m + 1);
        }
    }

    function closedPeriodFor(iso: string): ClosedPeriodRange | null {
        if (!blockClosedPeriods || closedPeriods.length === 0) {
            return null;
        }
        return closedPeriods.find((p) => iso >= p.starts_on && iso <= p.ends_on) ?? null;
    }

    function selectIso(iso: string) {
        if (closedPeriodFor(iso) !== null) {
            return;
        }
        onChange(iso);
        setOpen(false);
    }

    const displayLabel = useMemo(() => {
        if (!value) {
            return '';
        }
        return formatFinanceDate(value, globalMode);
    }, [value, globalMode]);

    const yearOptions = useMemo(() => {
        const baseYear = pickerCal === 'ethiopian' ? toCalendar(todayGc, ethiopicCal).year : todayGc.year;
        const years: number[] = [];
        for (let y = baseYear - 10; y <= baseYear + 10; y++) {
            years.push(y);
        }
        if (!years.includes(viewYear)) {
            years.push(viewYear);
            years.sort((a, b) => a - b);
        }
        return years;
    }, [pickerCal, todayGc, viewYear]);

    const todayString = todayGc.toString();
    const todayClosed = closedPeriodFor(todayString);
    const selectedString = selectedGc?.toString() ?? '';
    const hasClosedDaysInView = useMemo(
        () => blockClosedPeriods && gridDays.some((cell) => cell !== null && closedPeriodFor(cell.iso) !== null),
        [blockClosedPeriods, gridDays, closedPeriods],
    );

    return (
        <Popover open={open} onOpenChange={handleOpenChange}>
            <PopoverTrigger asChild>
                <button
                    id={id}
                    type="button"
                    disabled={disabled}
                    className={`flex h-9 w-full items-center justify-between gap-2 rounded-lg border border-input bg-background px-3 py-1.5 text-left text-xs shadow-xs transition-colors hover:bg-muted/30 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 ${className}`}
                >
                    <span className={`truncate ${displayLabel ? 'font-mono text-foreground' : 'text-muted-foreground'}`}>
                        {displayLabel || placeholder}
                    </span>
                    <span className="flex shrink-0 items-center gap-1 text-muted-foreground">
                        {clearable && value && !disabled && (
                            <span
                                role="button"
                                tabIndex={0}
                                aria-label="Clear date"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onChange('');
                                }}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' || e.key === ' ') {
                                        e.stopPropagation();
                                        onChange('');
                                    }
                                }}
                                className="rounded p-0.5 hover:bg-muted hover:text-foreground"
                            >
                                <X className="size-3" />
                            </span>
                        )}
                        <CalendarIcon className="size-3.5" />
                    </span>
                </button>
            </PopoverTrigger>

            <PopoverContent className="w-72 p-3" align="start">
                {/* Calendar switcher & Today */}
                <div className="mb-2.5 flex items-center justify-between gap-2 border-b border-border pb-2">
                    <div className="inline-flex rounded-md border border-input bg-muted/40 p-0.5 text-[11px]">
                        <button
                            type="button"
                            onClick={() => switchPickerCal('ethiopian')}
                            className={`rounded px-2 py-0.5 font-semibold transition-colors ${
                                pickerCal === 'ethiopian'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Ethiopian (EC)
                        </button>
                        <button
                            type="button"
                            onClick={() => switchPickerCal('gregorian')}
                            className={`rounded px-2 py-0.5 font-semibold transition-colors ${
                                pickerCal === 'gregorian'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Gregorian (GC)
                        </button>
                    </div>

                    <button
                        type="button"
                        disabled={todayClosed !== null}
                        title={todayClosed ? `Closed period: ${todayClosed.name}` : undefined}
                        onClick={() => selectIso(todayString)}
                        className="text-[11px] font-semibold text-primary hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground/50 disabled:no-underline"
                    >
                        Today
                    </button>
                </div>

                {/* Month & Year Navigation */}
                <div className="mb-2 flex items-center justify-between gap-1.5">
                    <button
                        type="button"
                        onClick={goPrevMonth}
                        aria-label="Previous month"
                        className="inline-grid size-7 place-items-center rounded-md border border-input bg-card text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <ChevronLeft className="size-4" />
                    </button>

                    <div className="flex items-center gap-1">
                        <select
                            aria-label="Month"
                            value={viewMonth}
                            onChange={(e) => setViewMonth(Number(e.target.value))}
                            className="h-7 rounded-md border border-input bg-background px-1.5 text-xs font-semibold text-foreground"
                        >
                            {pickerCal === 'ethiopian'
                                ? Array.from({ length: 13 }, (_, idx) => idx + 1).map((m) => (
                                      <option key={m} value={m}>
                                          {ETHIOPIAN_MONTHS_EN[m]}
                                      </option>
                                  ))
                                : GREGORIAN_MONTHS.map((label, idx) => (
                                      <option key={label} value={idx + 1}>
                                          {label}
                                      </option>
                                  ))}
                        </select>

                        <select
                            aria-label="Year"
                            value={viewYear}
                            onChange={(e) => setViewYear(Number(e.target.value))}
                            className="h-7 rounded-md border border-input bg-background px-1.5 font-mono text-xs font-semibold text-foreground"
                        >
                            {yearOptions.map((y) => (
                                <option key={y} value={y}>
                                    {y}
                                </option>
                            ))}
                        </select>
                    </div>

                    <button
                        type="button"
                        onClick={goNextMonth}
                        aria-label="Next month"
                        className="inline-grid size-7 place-items-center rounded-md border border-input bg-card text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <ChevronRight className="size-4" />
                    </button>
                </div>

                {/* Weekday Headers */}
                <div className="mb-1 grid grid-cols-7 text-center text-[10px] font-bold text-muted-foreground uppercase">
                    {WEEKDAYS.map((wd) => (
                        <div key={wd} className="py-1">
                            {wd}
                        </div>
                    ))}
                </div>

                {/* Day Grid */}
                <div className="grid grid-cols-7 gap-0.5 text-center text-xs">
                    {gridDays.map((cell, index) => {
                        if (!cell) {
                            return <div key={`blank-${index}`} className="h-8" />;
                        }
                        const isSelected = cell.iso === selectedString;
                        const isToday = cell.iso === todayString;
                        const closedPeriod = closedPeriodFor(cell.iso);
                        const isClosed = closedPeriod !== null;

                        return (
                            <button
                                key={cell.iso}
                                type="button"
                                disabled={isClosed}
                                title={closedPeriod ? `Closed period: ${closedPeriod.name}` : undefined}
                                onClick={() => selectIso(cell.iso)}
                                className={`h-8 rounded-md font-mono text-xs transition-colors ${
                                    isClosed
                                        ? 'cursor-not-allowed bg-muted/50 text-muted-foreground/45 line-through'
                                        : isSelected
                                          ? 'bg-primary font-bold text-primary-foreground'
                                          : isToday
                                            ? 'border border-primary/50 bg-primary/10 font-semibold text-primary hover:bg-primary/20'
                                            : 'text-foreground hover:bg-muted'
                                }`}
                            >
                                {cell.day}
                            </button>
                        );
                    })}
                </div>

                {hasClosedDaysInView && (
                    <div className="mt-2 flex items-center gap-1.5 rounded-md bg-muted/50 px-2 py-1 text-[10px] text-muted-foreground">
                        <Lock className="size-3 shrink-0" />
                        <span>Crossed-out dates belong to a closed fiscal period.</span>
                    </div>
                )}

                {value && (
                    <div className="mt-2.5 flex items-center justify-between border-t border-border pt-2 font-mono text-[11px] text-muted-foreground">
                        <span>GC: {value.slice(0, 10)}</span>
                        <span>EC: {formatEthiopianDate(value, 'en')}</span>
                    </div>
                )}
            </PopoverContent>
        </Popover>
    );
}
