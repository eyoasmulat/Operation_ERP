const MONTH = (date: Date, style: 'short' | 'long' = 'short') => date.toLocaleDateString('en-GB', { month: style });
const parse = (value: string) => new Date(`${value}T00:00:00`);

/** "Jul – Dec 2026", "Jul 2025 – Dec 2026" or "Jul 2026" from two ISO dates. */
export function periodText(start: string | null | undefined, end: string | null | undefined): string {
    if (!start || !end) {
        return '—';
    }

    const from = parse(start);
    const to = parse(end);

    if (from.getFullYear() === to.getFullYear() && from.getMonth() === to.getMonth()) {
        return `${MONTH(from)} ${from.getFullYear()}`;
    }

    return from.getFullYear() === to.getFullYear() ? `${MONTH(from)} – ${MONTH(to)} ${to.getFullYear()}` : `${MONTH(from)} ${from.getFullYear()} – ${MONTH(to)} ${to.getFullYear()}`;
}

/** "12 Nov" (with the year when it is not this year). */
export function shortDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = parse(value);
    const sameYear = date.getFullYear() === new Date().getFullYear();

    return date.toLocaleDateString('en-GB', sameYear ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' });
}

/** "12 Nov 2026" */
export function longDate(value: string | null | undefined): string {
    return value ? parse(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
}
