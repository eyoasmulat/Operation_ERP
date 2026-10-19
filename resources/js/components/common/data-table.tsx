import type { ReactNode } from 'react';

export type Column<T> = {
    header: string;
    cell: (row: T) => ReactNode;
    className?: string;
};

type Props<T> = {
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    emptyMessage?: string;
};

export default function DataTable<T>({ columns, rows, rowKey, emptyMessage = 'No records found.' }: Props<T>) {
    return (
        <div className="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
                <thead className="bg-slate-50">
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.header}
                                className={`px-4 py-3 text-left font-semibold text-slate-600 ${column.className ?? ''}`}
                            >
                                {column.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length} className="px-4 py-8 text-center text-slate-500">
                                {emptyMessage}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={rowKey(row)} className="hover:bg-slate-50">
                                {columns.map((column) => (
                                    <td key={column.header} className={`px-4 py-3 text-slate-700 ${column.className ?? ''}`}>
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}