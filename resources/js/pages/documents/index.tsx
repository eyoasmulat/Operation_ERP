import { Link, usePage } from '@inertiajs/react';
import { Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { FilterCheck, FilterSelect, recordOptions } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import DashboardFilterNote from '@/components/common/dashboard-filter-note';
import { Button } from '@/components/shadcn/button';

type PageProps = {
    types: { id: number; name: string; slug: string }[];
    categories: { id: number; name: string; slug: string }[];
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    owners: { id: number; name: string }[];
    filters: {
        type: string;
        category: string;
        status: string;
        unit: number | null;
        owner: string;
        mine: boolean;
        awaiting: boolean;
        expiring: boolean;
        review_due: boolean;
        archived_only: boolean;
        project: number | null;
        task: number | null;
        ticket: number | null;
        employee: number | null;
    };
    can: { upload: boolean; manageTypes: boolean };
};

const columns: YajraColumn[] = [
    { data: 'title', title: 'Document' },
    { data: 'kind', title: 'Type', orderable: false, searchable: false },
    { data: 'owner', title: 'Owner / department', orderable: false, searchable: false },
    { data: 'state', title: 'Status', orderable: false, searchable: false },
    { data: 'dates', title: 'Dates', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

const idParam = (value: number | null) => (value === null ? '' : String(value));

export default function DocumentsIndex() {
    const { types, categories, statuses, units, owners, filters, can } = usePage<PageProps>().props;
    const [type, setType] = useState(filters.type);
    const [category, setCategory] = useState(filters.category);
    const [status, setStatus] = useState(filters.status);
    const [unit, setUnit] = useState(idParam(filters.unit));
    const [owner, setOwner] = useState(filters.owner);
    const [mine, setMine] = useState(filters.mine);
    const [expiring, setExpiring] = useState(filters.expiring);
    const [reviewDue, setReviewDue] = useState(filters.review_due);
    const [archived, setArchived] = useState(filters.archived_only);

    const note = filters.awaiting
        ? 'documents waiting for your review'
        : filters.project || filters.task || filters.ticket || filters.employee
          ? 'documents linked to one record'
          : null;

    return (
        <AccessShell
            variant="hero"
            title="Documents"
            description="The company's controlled documents: numbered, versioned, reviewed and linked to the work they belong to."
            actions={
                <>
                    {can.manageTypes && (
                        <Button variant="outline" asChild>
                            <Link href="/documents/taxonomy">
                                <Tags /> Types & categories
                            </Link>
                        </Button>
                    )}
                    {can.upload && (
                        <Button asChild>
                            <Link href="/documents/create">
                                <Plus /> New document
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            {note && <DashboardFilterNote label={note} clearHref="/documents" />}

            <div className="filter-panel flex flex-wrap items-center gap-3">
                <FilterSelect label="Type" value={type} onChange={setType} options={types.map((t) => ({ value: t.slug, label: t.name }))} />
                <FilterSelect label="Category" value={category} onChange={setCategory} options={categories.map((c) => ({ value: c.name, label: c.name }))} />
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Department" value={unit} onChange={setUnit} options={units.map((u) => ({ value: String(u.id), label: u.name }))} />
                <FilterSelect label="Owner" value={owner} onChange={setOwner} options={owners.map((o) => ({ value: String(o.id), label: o.name }))} />
                <FilterCheck id="docs-mine" label="Mine" checked={mine} onChange={setMine} />
                <FilterCheck id="docs-expiring" label="Expiring or expired" checked={expiring} onChange={setExpiring} />
                <FilterCheck id="docs-review" label="Due for review" checked={reviewDue} onChange={setReviewDue} />
                <FilterCheck id="docs-archived" label="Archived" checked={archived} onChange={setArchived} />
            </div>

            <YajraTable
                ajaxUrl="/documents/data"
                columns={columns}
                order={null}
                variant="cards"
                params={{
                    type,
                    category,
                    status,
                    unit,
                    owner,
                    mine: mine ? '1' : '',
                    expiring: expiring ? '1' : '',
                    review_due: reviewDue ? '1' : '',
                    archived_only: archived ? '1' : '',
                    awaiting: filters.awaiting ? '1' : '',
                    project: idParam(filters.project),
                    task: idParam(filters.task),
                    ticket: idParam(filters.ticket),
                    employee: idParam(filters.employee),
                }}
                emptyMessage="No documents to show."
                searchPlaceholder="Search by title, number or file name"
            />
        </AccessShell>
    );
}
