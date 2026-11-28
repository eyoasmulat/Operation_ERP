
export type AttendanceTone =
    | 'green'
    | 'amber'
    | 'red'
    | 'slate'
    | 'indigo';

export type AttendanceStatusOption = {
    id?: number;
    value?: string;
    code?: string;
    label?: string;
    name?: string;
    color?: string | null;
};

export const time = (value: string | null) =>
    value === null
        ? '-'
        : new Date(value).toLocaleTimeString([], {
              hour: '2-digit',
              minute: '2-digit',
          });

export const dateTime = (value: string | null) =>
    value === null ? '-' : new Date(value).toLocaleString();

export const duration = (minutes: number | null) =>
    minutes === null
        ? '-'
        : `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

export const statusTone = (
    status: string | AttendanceStatusOption | null | undefined,
): AttendanceTone => {
    const value =
        typeof status === 'string'
            ? status
            : status?.value ?? status?.code ?? '';

    switch (value.toLowerCase()) {
        case 'present':
        case 'remote':
            return 'green';

        case 'late':
        case 'half_day':
            return 'amber';

        case 'absent':
            return 'red';

        default:
            return 'slate';
    }
};

export const weekdays: { value: number; label: string }[] = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

const pad = (n: number) => String(n).padStart(2, '0');

/** "26 Oct 2026" from a YYYY-MM-DD value. */
export const shortDate = (value: string) => {
    const [year, month, day] = value.split('-').map(Number);

    return year && month && day
        ? `${day} ${MONTHS[month - 1]} ${year}`
        : value;
};

/** "26 Oct 2026, 08:30" from a datetime-local value. */
export const shortDateTime = (value: string) => {
    const [date, clock] = value.split('T');

    return clock
        ? `${shortDate(date)}, ${clock.slice(0, 5)}`
        : shortDate(date);
};

/** "Oct 2026" from a YYYY-MM value. */
export const monthLabel = (value: string) => {
    const [year, month] = value.split('-').map(Number);

    return year && month
        ? `${MONTHS[month - 1]} ${year}`
        : value;
};

/** Long date from a YYYY-MM-DD value. */
export const longDate = (value: string, withYear = false) =>
    new Date(`${value}T12:00:00`).toLocaleDateString('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        ...(withYear ? { year: 'numeric' as const } : {}),
    });

/** "08:52" in the viewer's own clock. */
export const clock = (value: string | null) =>
    value === null
        ? '-'
        : (() => {
              const d = new Date(value);
              return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
          })();

/**
 * Converts a status code or lookup object into a readable label.
 *
 * statusName('half_day') -> 'Half day'
 * statusName({ value: 'present', label: 'Present' }) -> 'Present'
 */
export const statusName = (
    status:
        | string
        | AttendanceStatusOption
        | null
        | undefined,
): string => {
    if (!status) {
        return 'Unknown';
    }

    const label =
        typeof status === 'string'
            ? status
            : status.label ||
              status.name ||
              status.value ||
              status.code ||
              'Unknown';

    return label
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (character) =>
            character.toUpperCase(),
        );
};

/** "October 2026" from a YYYY-MM value. */
export const longMonthLabel = (value: string) => {
    const [year, month] = value.split('-').map(Number);

    return year && month
        ? new Date(year, month - 1, 1).toLocaleDateString(
              'en-GB',
              {
                  month: 'long',
                  year: 'numeric',
              },
          )
        : value;
};
