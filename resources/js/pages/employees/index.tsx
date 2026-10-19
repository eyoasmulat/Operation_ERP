import { FormEvent, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Table, inputClass, linkButton, primaryButton } from '../../components/access/ui';

type EmployeeRow = {
    id: number;
    employee_number: string;
    full_name: string;
    job_title: string | null;
    employment_status: string;
    unit: string | null;
    manager: string | null;
    has_login: boolean;
    archived: boolean;
};

type EmployeesPageProps = {
    employees: {
        data: EmployeeRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { search: string; status: string; unit: number | null; archived: boolean };
    units: { id: number; name: string }[];
    statuses: string[];
    can: { create: boolean; viewArchived: boolean };
};

export default function EmployeesIndex() {
    const { employees, filters, units, statuses, can } = usePage<EmployeesPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [archived, setArchived] = useState(filters.archived);

    function apply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/employees', { search, status, unit, archived: archived ? 1 : '' }, { preserveState: true });
    }

    return (
        <AccessShell title="Employees">
            <p className="max-w-3xl text-sm text-slate-600">You only see the employee records your role&apos;s data scope, and any shares or cross-department rules, allow.</p>

            {can.create && (
                <div>
                    <Link href="/employees/create" className={primaryButton}>
                        New employee
                    </Link>
                </div>
            )}

            <form onSubmit={apply} className="grid gap-3 sm:grid-cols-5" role="search">
                <input aria-label="Search employees" className={`${inputClass} sm:col-span-2`} value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Name, number or email" />
                <select aria-label="Status" className={inputClass} value={status} onChange={(event) => setStatus(event.target.value)}>
                    <option value="">Any status</option>
                    {statuses.map((item) => (
                        <option key={item} value={item}>
                            {item}
                        </option>
                    ))}
                </select>
                <select aria-label="Unit" className={inputClass} value={unit} onChange={(event) => setUnit(event.target.value)}>
                    <option value="">Any unit</option>
                    {units.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
                <button type="submit" className={primaryButton}>
                    Filter
                </button>
                {can.viewArchived && (
                    <label className="flex items-center gap-2 text-sm text-slate-700 sm:col-span-5">
                        <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={archived} onChange={(event) => setArchived(event.target.checked)} />
                        Show archived records only
                    </label>
                )}
            </form>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Number</th>
                        <th className="px-4 py-3 font-medium">Name</th>
                        <th className="px-4 py-3 font-medium">Title</th>
                        <th className="px-4 py-3 font-medium">Unit</th>
                        <th className="px-4 py-3 font-medium">Manager</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {employees.data.length === 0 && (
                        <tr>
                            <td colSpan={7} className="px-4 py-6 text-center text-slate-500">
                                No employee records to show.
                            </td>
                        </tr>
                    )}
                    {employees.data.map((employee) => (
                        <tr key={employee.id}>
                            <td className="px-4 py-3 font-mono text-xs text-slate-600">{employee.employee_number}</td>
                            <td className="px-4 py-3 text-slate-900">
                                {employee.full_name} {!employee.has_login && <Badge tone="slate">no login</Badge>}
                            </td>
                            <td className="px-4 py-3 text-slate-600">{employee.job_title}</td>
                            <td className="px-4 py-3 text-slate-600">{employee.unit}</td>
                            <td className="px-4 py-3 text-slate-600">{employee.manager}</td>
                            <td className="px-4 py-3">
                                <Badge tone={employee.archived ? 'amber' : 'green'}>{employee.archived ? 'archived' : employee.employment_status}</Badge>
                            </td>
                            <td className="px-4 py-3 text-right">
                                <Link href={`/employees/${employee.id}`} className={linkButton}>
                                    Open
                                </Link>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>

            <nav className="flex flex-wrap gap-2" aria-label="Pagination">
                {employees.links.map((link, index) =>
                    link.url ? (
                        <Link
                            key={index}
                            href={link.url}
                            className={`rounded px-3 py-1 text-sm ${link.active ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200'}`}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ) : null,
                )}
            </nav>
        </AccessShell>
    );
}
