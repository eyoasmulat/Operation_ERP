import type { ReactNode } from 'react';

export type Column<T> = {
    header: string;
    cell: (row: T) => ReactNode;
};

type Props<T> = {
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    emptyMessage?: string;
};

export default function DataTable<T>({ columns, rows, rowKey, emptyMessage = 'No records found.' }: Props<T>) {
    if (rows.length === 0) {
        return (
            <div className="rounded-xl bg-white p-8 text-center text-sm text-slate-500 shadow-sm ring-1 ring-slate-200">
                {emptyMessage}
            </div>
        );
    }

    return (
        <div className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead className="bg-slate-50">
                    <tr>
                        {columns.map((column) => (
                            <th key={column.header} scope="col" className="px-4 py-3 font-medium text-slate-600">
                                {column.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((row) => (
                        <tr key={rowKey(row)} className="hover:bg-slate-50">
                            {columns.map((column) => (
                                <td key={column.header} className="px-4 py-3 text-slate-800">
                                    {column.cell(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
