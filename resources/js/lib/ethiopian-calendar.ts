import { useEffect, useState } from 'react';
import { CalendarDate, EthiopicCalendar, GregorianCalendar, parseDate, toCalendar } from '@internationalized/date';

export type CalendarMode = 'gregorian' | 'ethiopian' | 'dual';

export const ETHIOPIAN_MONTHS_EN: Record<number, string> = {
    1: 'Meskerem',
    2: 'Tikimt',
    3: 'Hidar',
    4: 'Tahsas',
    5: 'Tir',
    6: 'Yekatit',
    7: 'Megabit',
    8: 'Miazia',
    9: 'Ginbot',
    10: 'Sene',
    11: 'Hamle',
    12: 'Nehase',
    13: 'Pagume',
};

export const ETHIOPIAN_MONTHS_AM: Record<number, string> = {
    1: 'መስከረም',
    2: 'ጥቅምት',
    3: 'ኅዳር',
    4: 'ታኅሣሥ',
    5: 'ጥር',
    6: 'የካቲት',
    7: 'መጋቢት',
    8: 'ሚያዝያ',
    9: 'ግንቦት',
    10: 'ሰኔ',
    11: 'ሐምሌ',
    12: 'ነሐሴ',
    13: 'ጳጉሜን',
};

const ethiopicCal = new EthiopicCalendar();
const gregorianCal = new GregorianCalendar();
const STORAGE_KEY = 'finance_calendar_mode';
const EVENT_NAME = 'finance-calendar-mode-changed';

export function getCalendarMode(): CalendarMode {
    if (typeof window === 'undefined') {
        return 'dual';
    }
    const stored = window.localStorage.getItem(STORAGE_KEY);
    if (stored === 'gregorian' || stored === 'ethiopian' || stored === 'dual') {
        return stored;
    }
    return 'dual';
}

export function setCalendarMode(mode: CalendarMode): void {
    if (typeof window === 'undefined') {
        return;
    }
    window.localStorage.setItem(STORAGE_KEY, mode);
    window.dispatchEvent(new CustomEvent(EVENT_NAME, { detail: mode }));
}

export function useCalendarMode(): [CalendarMode, (mode: CalendarMode) => void] {
    const [mode, setModeState] = useState<CalendarMode>(() => getCalendarMode());

    useEffect(() => {
        const handler = (event: Event) => {
            const custom = event as CustomEvent<CalendarMode>;
            if (custom.detail) {
                setModeState(custom.detail);
            }
        };
        window.addEventListener(EVENT_NAME, handler);
        return () => window.removeEventListener(EVENT_NAME, handler);
    }, []);

    return [
        mode,
        (next: CalendarMode) => {
            setModeState(next);
            setCalendarMode(next);
        },
    ];
}

export function gregorianToEthiopian(isoDate: string | null | undefined): { year: number; month: number; day: number } | null {
    if (!isoDate) {
        return null;
    }
    const clean = isoDate.slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(clean)) {
        return null;
    }
    try {
        const gc = parseDate(clean);
        const ec = toCalendar(gc, ethiopicCal);
        return { year: ec.year, month: ec.month, day: ec.day };
    } catch {
        return null;
    }
}

export function ethiopianToGregorian(year: number, month: number, day: number): string {
    const ec = new CalendarDate(ethiopicCal, 'AM', year, month, day);
    const gc = toCalendar(ec, gregorianCal);
    return gc.toString();
}

export function formatEthiopianDate(isoDate: string | null | undefined, locale: 'en' | 'am' = 'en'): string {
    const ec = gregorianToEthiopian(isoDate);
    if (!ec) {
        return '—';
    }
    if (locale === 'am') {
        const month = ETHIOPIAN_MONTHS_AM[ec.month] ?? String(ec.month);
        return `${ec.day} ${month} ${ec.year} ዓ.ም.`;
    }
    const month = ETHIOPIAN_MONTHS_EN[ec.month] ?? String(ec.month);
    return `${month} ${ec.day}, ${ec.year} EC`;
}

export function formatFinanceDate(isoDate: string | null | undefined, mode: CalendarMode): string {
    if (!isoDate) {
        return '—';
    }
    const clean = isoDate.slice(0, 10);
    if (mode === 'gregorian') {
        return clean;
    }
    const ec = formatEthiopianDate(clean, 'en');
    if (mode === 'ethiopian') {
        return ec;
    }
    return `${clean} (${ec})`;
}

/**
 * Official Ethiopian Fiscal Year range (Hamle 1 of year-1 -> Sene 30 of year).
 * Example: EC 2018 => 2025-07-08 -> 2026-07-07.
 */
export function ethiopianFiscalYearRange(ecYear: number): { name: string; starts_on: string; ends_on: string } {
    return {
        name: `FY ${ecYear} EC`,
        starts_on: ethiopianToGregorian(ecYear - 1, 11, 1),
        ends_on: ethiopianToGregorian(ecYear, 10, 30),
    };
}

export function currentEthiopianFiscalYear(): number {
    const todayIso = new Date().toISOString().slice(0, 10);
    const ec = gregorianToEthiopian(todayIso);
    if (!ec) {
        return new Date().getFullYear() - 7;
    }
    // Ethiopian fiscal year starts on Hamle 1 (month 11).
    return ec.month >= 11 ? ec.year + 1 : ec.year;
}
