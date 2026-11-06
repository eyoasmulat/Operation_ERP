import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import RelatedActivities from '../../../components/crm/related-activities';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ActivityRow, CrmLookups, CustomerRow, OpportunityRow } from '../../../types/crm';
import AuditHistory from '../../../components/audit/audit-history';

type TicketItem = {
    id: number;
    ticket_number: string;
    title: string;
    status: string;
    priority: string;
    target_resolution_on?: string | null;
    crm_meta?: {
        channel: string | null;
        first_response_at: string | null;
        sla_response_due_at: string | null;
        is_sla_breached: boolean;
        sla_status: string;
        contact?: { id: number; name: string } | null;
    } | null;
};
type DocumentItem = {
    id: number;
    original_filename: string;
    size_bytes: number | null;
    created_at: string;
    uploader?: { name: string } | null;
};
type ServiceItem = {
    id: number;
    status: string;
    starts_on: string;
    ends_on: string | null;
    notes: string | null;
    product?: { name: string } | null;
};
type ProjectItem = { id: number; name: string; project_number?: string; status?: string };

type CustomerDetail = CustomerRow & {
    tickets?: TicketItem[];
    documents?: DocumentItem[];
    contracted_services?: ServiceItem[];
    projects?: ProjectItem[];
    opportunities?: OpportunityRow[];
};

type Props = {
    customer: CustomerDetail;
    displayName?: string;
    section?: 'overview' | 'commercial' | 'documents' | 'tickets';
    activities?: ActivityRow[];
    products?: CrmLookups['products'];
    projects?: CrmLookups['projects'];
};

const label = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const day = (value?: string | null) => (value ? value.slice(0, 10) : '—');

function formatSize(bytes: number | null): string {
    if (bytes == null) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-sm text-foreground">{children || '—'}</dd>
        </div>
    );
}

function Section({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-foreground">{title}</h2>
                {actions}
            </div>
            <div className="mt-4">{children}</div>
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

function DocumentUpload({ customerId }: { customerId: number }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const [inputKey, setInputKey] = useState(0);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!form.data.file) {
            return;
        }

        form.post(`/crm/customers/${customerId}/documents`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setInputKey((key) => key + 1);
            },
        });
    }

    return (
        <form onSubmit={submit} className="mt-4 flex flex-wrap items-start gap-3 border-t border-border pt-4">
            <div>
                <input
                    key={inputKey}
                    type="file"
                    aria-label="Document file"
                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                    className="text-sm"
                />
                {form.errors.file && <p className="mt-1 text-sm text-red-600">{form.errors.file}</p>}
                <p className="mt-1 text-xs text-muted-foreground">Up to 10 MB.</p>
            </div>
            <Button type="submit" loading={form.processing}>
                Upload document
            </Button>
        </form>
    );
}

function ServiceForm({ customerId, products }: { customerId: number; products: NonNullable<CrmLookups['products']> }) {
    const form = useForm({ product_id: '', status: 'active', starts_on: '', ends_on: '', notes: '' });
    const { data, setData, errors, processing } = form;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/customers/${customerId}/services`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <form onSubmit={submit} className="mt-4 space-y-4 border-t border-border pt-4">
            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <FormField label="Service" htmlFor="service_product_id" error={errors.product_id} required>
                    <Select
                        id="service_product_id"
                        value={data.product_id}
                        onChange={(e) => setData('product_id', e.target.value)}
                        hasError={!!errors.product_id}
                    >
                        <option value="">Select a service</option>
                        {products.map((product) => (
                            <option key={product.id} value={product.id}>
                                {product.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Status" htmlFor="service_status" error={errors.status} required>
                    <Select
                        id="service_status"
                        value={data.status}
                        onChange={(e) => setData('status', e.target.value)}
                        hasError={!!errors.status}
                    >
                        <option value="active">Active</option>
                        <option value="expired">Expired</option>
                        <option value="cancelled">Cancelled</option>
                    </Select>
                </FormField>
                <FormField label="Starts on" htmlFor="service_starts_on" error={errors.starts_on} required>
                    <Input
                        id="service_starts_on"
                        type="date"
                        value={data.starts_on}
                        onChange={(e) => setData('starts_on', e.target.value)}
                        hasError={!!errors.starts_on}
                    />
                </FormField>
                <FormField label="Ends on" htmlFor="service_ends_on" error={errors.ends_on}>
                    <Input
                        id="service_ends_on"
                        type="date"
                        value={data.ends_on}
                        onChange={(e) => setData('ends_on', e.target.value)}
                        hasError={!!errors.ends_on}
                    />
                </FormField>
            </div>
            <FormField label="Notes" htmlFor="service_notes" error={errors.notes}>
                <Textarea
                    id="service_notes"
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                    hasError={!!errors.notes}
                />
            </FormField>
            <Button type="submit" loading={processing}>
                Add service
            </Button>
        </form>
    );
}

function ProjectLinkForm({
    customerId,
    available,
}: {
    customerId: number;
    available: NonNullable<CrmLookups['projects']>;
}) {
    const form = useForm({ project_id: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/customers/${customerId}/projects`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <form onSubmit={submit} className="mt-4 flex flex-wrap items-start gap-3 border-t border-border pt-4">
            <FormField label="Link a project" htmlFor="link_project_id" error={form.errors.project_id}>
                <Select
                    id="link_project_id"
                    value={form.data.project_id}
                    onChange={(e) => form.setData('project_id', e.target.value)}
                    hasError={!!form.errors.project_id}
                    className="min-w-64"
                >
                    <option value="">Select a project</option>
                    {available.map((project) => (
                        <option key={project.id} value={project.id}>
                            {project.project_number ? `${project.project_number} — ${project.name}` : project.name}
                        </option>
                    ))}
                </Select>
            </FormField>
            <div className="pt-6">
                <Button type="submit" loading={form.processing}>
                    Link project
                </Button>
            </div>
        </form>
    );
}

export default function CustomersShow({
    customer,
    displayName,
    section = 'overview',
    activities = [],
    products = [],
    projects = [],
}: Props) {
    const title = displayName ?? customer.number;
    const status = typeof customer.status === 'string' ? customer.status : 'active';
    const ownerName = typeof customer.owner === 'string' ? customer.owner : customer.owner?.name;

    const tickets = customer.tickets ?? [];
    const documents = customer.documents ?? [];
    const services = customer.contracted_services ?? [];
    const linked = customer.projects ?? [];
    const opportunities = customer.opportunities ?? [];
    const linkedIds = new Set(linked.map((project) => project.id));
    const availableProjects = projects.filter((project) => !linkedIds.has(project.id));

    const subnavItems: SubnavItem[] = [
        { label: 'Overview & Activity', href: `/crm/customers/${customer.id}`, exact: true },
        { label: 'Commercial & Projects', href: `/crm/customers/${customer.id}/commercial` },
        { label: 'Documents', href: `/crm/customers/${customer.id}/documents` },
        { label: 'Tickets & SLA', href: `/crm/customers/${customer.id}/tickets` },
    ];

    const activeSection = section || 'overview';

    return (
        <>
            <Head title={title} />
            <PageHeader
                breadcrumbs={[{ label: 'CRM', href: '/crm/customers' }, { label: 'Customers', href: '/crm/customers' }, { label: title }]}
                title={title}
                description={customer.number}
                actions={
                    <>
                        <ButtonLink href={`/crm/activities/create?type=meeting&related_type=customer&related_id=${customer.id}`} variant="outline">
                            Schedule Meeting
                        </ButtonLink>
                        <ButtonLink href={`/crm/leads/create?entry_mode=existing_customer&customer_id=${customer.id}`} variant="outline">
                            Add Lead
                        </ButtonLink>
                        <ButtonLink href="/crm/customers" variant="outline">
                            Back to customers
                        </ButtonLink>
                        <ButtonLink href={`/crm/customers/${customer.id}/edit`}>Edit customer</ButtonLink>
                    </>
                }
            />
            <ModuleSubnav items={subnavItems} className="flex lg:flex" />
            <FlashMessage />

            <div className="space-y-6">
                {activeSection === 'overview' && (
                    <>
                        <section className="rounded-2xl border border-border bg-card p-6">
                            <dl className="grid gap-4 md:grid-cols-2">
                                <Detail label="Status">
                                    <StatusBadge status={status} label={status} />
                                </Detail>
                                <Detail label="Owner">{ownerName}</Detail>
                                <Detail label="Party type">{customer.party_type}</Detail>
                                <Detail label="Customer since">{customer.customer_since ?? '—'}</Detail>
                                <Detail label="Organization">
                                    {customer.organization ? (
                                        <Link
                                            href={`/crm/organizations/${customer.organization.id}`}
                                            className="text-primary hover:text-brand-teal-hover"
                                        >
                                            {customer.organization.name}
                                        </Link>
                                    ) : (
                                        '—'
                                    )}
                                </Detail>
                                <Detail label="Contact">
                                    {customer.contact
                                        ? fullName(customer.contact.first_name, customer.contact.last_name)
                                        : '—'}
                                </Detail>
                                <Detail label="Contact email">{customer.contact?.email}</Detail>
                                <Detail label="Contact phone">{customer.contact?.phone}</Detail>
                            </dl>
                            {customer.notes && <p className="mt-4 whitespace-pre-line text-sm text-foreground">{customer.notes}</p>}
                        </section>

                        <RelatedActivities activities={activities} relatedType="customer" relatedId={customer.id} />
                        <AuditHistory type="customer" id={customer.id} />
                    </>
                )}

                {activeSection === 'commercial' && (
                    <>
                        <Section title="Opportunities">
                            {opportunities.length === 0 ? (
                                <Empty>No opportunities for this customer yet.</Empty>
                            ) : (
                                <ul className="divide-y divide-border text-sm">
                                    {opportunities.map((opportunity) => (
                                        <li key={opportunity.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <Link
                                                href={`/crm/opportunities/${opportunity.id}`}
                                                className="text-primary hover:text-brand-teal-hover"
                                            >
                                                {opportunity.number} — {opportunity.name}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {opportunity.stage?.name ?? '—'} ·{' '}
                                                {`${opportunity.currency ?? ''} ${Number(opportunity.estimated_amount ?? 0).toLocaleString()}`.trim()}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>

                        <Section title="Contracted services">
                            {services.length === 0 ? (
                                <Empty>No contracted services yet.</Empty>
                            ) : (
                                <ul className="divide-y divide-border text-sm">
                                    {services.map((service) => (
                                        <li key={service.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <span className="text-foreground">
                                                {service.product?.name ?? 'Service'}
                                                {service.notes && <span className="ml-2 text-muted-foreground">{service.notes}</span>}
                                            </span>
                                            <span className="flex items-center gap-3 text-muted-foreground">
                                                {day(service.starts_on)} → {day(service.ends_on)}
                                                <StatusBadge status={service.status} label={label(service.status)} />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <ServiceForm customerId={customer.id} products={products} />
                        </Section>

                        <Section title="Projects">
                            {linked.length === 0 ? (
                                <Empty>No projects linked yet.</Empty>
                            ) : (
                                <ul className="divide-y divide-border text-sm">
                                    {linked.map((project) => (
                                        <li key={project.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <Link href={`/projects/${project.id}`} className="text-primary hover:text-brand-teal-hover">
                                                {project.project_number ? `${project.project_number} — ` : ''}
                                                {project.name}
                                            </Link>
                                            {project.status && <span className="text-muted-foreground">{label(project.status)}</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <ProjectLinkForm customerId={customer.id} available={availableProjects} />
                        </Section>
                    </>
                )}

                {activeSection === 'documents' && (
                    <Section title="Documents">
                        {documents.length === 0 ? (
                            <Empty>No documents uploaded yet.</Empty>
                        ) : (
                            <ul className="divide-y divide-border text-sm">
                                {documents.map((document) => (
                                    <li key={document.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <a
                                            href={`/crm/customers/${customer.id}/documents/${document.id}`}
                                            className="text-primary hover:text-brand-teal-hover"
                                        >
                                            {document.original_filename}
                                        </a>
                                        <span className="text-muted-foreground">
                                            {formatSize(document.size_bytes)} · {document.uploader?.name ?? 'Unknown'} ·{' '}
                                            {day(document.created_at)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <DocumentUpload customerId={customer.id} />
                    </Section>
                )}

                {activeSection === 'tickets' && (
                    <Section
                        title="Support & Operational Tickets"
                        actions={
                            <ButtonLink href={`/crm/tickets/create?customer_id=${customer.id}`} variant="secondary">
                                New ticket
                            </ButtonLink>
                        }
                    >
                        {tickets.length === 0 ? (
                            <Empty>No tickets for this customer yet.</Empty>
                        ) : (
                            <ul className="divide-y divide-border text-sm">
                                {tickets.map((ticket) => (
                                    <li key={ticket.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <div className="space-y-0.5">
                                            <div className="flex items-center gap-2">
                                                <Link href={`/crm/tickets/${ticket.id}`} className="font-semibold text-primary hover:underline">
                                                    {ticket.ticket_number} — {ticket.title}
                                                </Link>
                                                {ticket.crm_meta?.channel && (
                                                    <span className="rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium uppercase text-muted-foreground">
                                                        {ticket.crm_meta.channel}
                                                    </span>
                                                )}
                                            </div>
                                            {ticket.crm_meta?.contact && (
                                                <div className="text-xs text-muted-foreground">
                                                    Contact: {ticket.crm_meta.contact.name}
                                                </div>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            {ticket.crm_meta && (
                                                ticket.crm_meta.first_response_at ? (
                                                    <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                                        Responded
                                                    </span>
                                                ) : ticket.crm_meta.is_sla_breached ? (
                                                    <span className="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                                                        SLA Breached
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700">
                                                        Pending SLA
                                                    </span>
                                                )
                                            )}
                                            <span className="text-xs capitalize text-muted-foreground">{label(ticket.priority)}</span>
                                            <StatusBadge status={ticket.status} label={label(ticket.status)} />
                                            <Link href={`/crm/tickets/${ticket.id}`} className="text-xs font-medium text-primary hover:underline">
                                                View &rarr;
                                            </Link>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>
                )}
            </div>
        </>
    );
}

CustomersShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
