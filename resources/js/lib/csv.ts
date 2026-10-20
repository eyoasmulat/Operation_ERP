/** Escape a CSV cell (RFC 4180-ish). */
function escapeCell(value: string | number | null | undefined): string {
    const text = value === null || value === undefined ? '' : String(value);
    if (/[",\n\r]/.test(text)) {
        return `"${text.replace(/"/g, '""')}"`;
    }

    return text;
}

export type CsvColumn<T> = {
    header: string;
    value: (row: T) => string | number | null | undefined;
};

/** Download rows as a CSV file in the browser. */
export function downloadCsv<T>(filename: string, columns: CsvColumn<T>[], rows: T[]): void {
    const header = columns.map((column) => escapeCell(column.header)).join(',');
    const body = rows.map((row) => columns.map((column) => escapeCell(column.value(row))).join(',')).join('\n');
    const blob = new Blob([`${header}\n${body}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename.endsWith('.csv') ? filename : `${filename}.csv`;
    link.click();
    URL.revokeObjectURL(url);
}
