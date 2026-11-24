import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import type { FormOptions } from '@/types/documents';

export type DocumentFormData = {
    title: string;
    description: string;
    document_type: string;
    category: string;
    tags: string;
    document_date: string;
    confidentiality: string;
    owner_id: string;
    organizational_unit_id: string;
    reviewer_user_id: string;
    expires_on: string;
    review_due_on: string;
    url: string;
};

type Props = {
    data: DocumentFormData;
    setData: <K extends keyof DocumentFormData>(key: K, value: DocumentFormData[K]) => void;
    errors: Partial<Record<keyof DocumentFormData, string>>;
    options: FormOptions;
    /** Id prefix so two forms on one page never share ids. */
    idPrefix: string;
    /** Link documents store a URL instead of a file; show the editable link field for them. */
    link?: boolean;
};

/** The metadata fields shared by the "new document" form and the "edit details" form. */
export default function DocumentFields({ data, setData, errors, options, idPrefix, link = false }: Props) {
    const id = (name: string) => `${idPrefix}-${name}`;

    return (
        <div className="space-y-6">
            {/* Classification & Definition Area */}
            <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-4">
                <div className="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                    Document Taxonomy & Identification
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="md:col-span-2">
                        <Field label="Document Title" htmlFor={id('title')} error={errors.title} required>
                            <input
                                id={id('title')}
                                className={`${inputClass} font-medium`}
                                placeholder="e.g. FY26 Master Services Agreement - Acme Corp"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                required
                                maxLength={255}
                            />
                        </Field>
                    </div>

                    {link && (
                        <div className="md:col-span-2">
                            <Field label="Link URL" htmlFor={id('url')} error={errors.url} hint="Only http(s) addresses. This document opens the link instead of a file." required>
                                <input
                                    id={id('url')}
                                    type="url"
                                    className={inputClass}
                                    placeholder="https://example.com/document"
                                    value={data.url}
                                    onChange={(e) => setData('url', e.target.value)}
                                    required
                                    maxLength={2000}
                                />
                            </Field>
                        </div>
                    )}

                    <Field label="Document Type" htmlFor={id('type')} error={errors.document_type} hint="Its code forms the document sequence number." required>
                        <select id={id('type')} className={selectClass} value={data.document_type} onChange={(e) => setData('document_type', e.target.value)} required>
                            <option value="">Choose a type…</option>
                            {options.types.map((t) => (
                                <option key={t.id} value={t.slug}>
                                    {t.name}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <Field label="Category" htmlFor={id('category')} error={errors.category} required>
                        <select id={id('category')} className={selectClass} value={data.category} onChange={(e) => setData('category', e.target.value)} required>
                            <option value="">Choose a category…</option>
                            {options.categories.map((c) => (
                                <option key={c.id} value={c.name}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <Field label="Document Date" htmlFor={id('date')} error={errors.document_date} hint="Official effective or execution date.">
                        <input id={id('date')} type="date" className={inputClass} value={data.document_date} onChange={(e) => setData('document_date', e.target.value)} />
                    </Field>

                    <Field label="Search Tags" htmlFor={id('tags')} error={errors.tags} hint="Comma-separated keywords (e.g. legal, vendor, 2026).">
                        <input id={id('tags')} className={inputClass} placeholder="contract, vendor, legal" value={data.tags} onChange={(e) => setData('tags', e.target.value)} maxLength={500} />
                    </Field>

                    <div className="md:col-span-2">
                        <Field label="Description & Notes" htmlFor={id('desc')} error={errors.description} hint="Summary of document purpose, key terms, or administrative notes.">
                            <textarea
                                id={id('desc')}
                                rows={3}
                                className={textareaClass}
                                placeholder="Outline document scope, key clauses, or reference details…"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                maxLength={5000}
                            />
                        </Field>
                    </div>
                </div>
            </div>

            {/* Governance & Access Level Area */}
            <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-4">
                <div className="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                    Access Level & Ownership
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Field label="Access Level / Confidentiality" htmlFor={id('conf')} error={errors.confidentiality} hint="Confidential documents are restricted to the owner and cleared personnel.">
                        <select id={id('conf')} className={selectClass} value={data.confidentiality} onChange={(e) => setData('confidentiality', e.target.value)}>
                            {options.confidentiality.map((c) => (
                                <option key={c} value={c}>
                                    {c.charAt(0).toUpperCase() + c.slice(1)}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <Field label="Department / Unit" htmlFor={id('unit')} error={errors.organizational_unit_id} hint="Department team members can access if role scopes permit.">
                        <select id={id('unit')} className={selectClass} value={data.organizational_unit_id} onChange={(e) => setData('organizational_unit_id', e.target.value)}>
                            <option value="">No department (Owner only)</option>
                            {options.units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </select>
                    </Field>

                    {options.canAssignOwner && (
                        <Field label="Document Owner" htmlFor={id('owner')} error={errors.owner_id} hint="Accountable custodian for this document.">
                            <select id={id('owner')} className={selectClass} value={data.owner_id} onChange={(e) => setData('owner_id', e.target.value)}>
                                <option value="">Me (Current User)</option>
                                {options.users.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}

                    <Field label="Reviewer / Approver" htmlFor={id('reviewer')} error={errors.reviewer_user_id} hint="Required to approve and publish. Must hold document approval permissions.">
                        <select id={id('reviewer')} className={selectClass} value={data.reviewer_user_id} onChange={(e) => setData('reviewer_user_id', e.target.value)}>
                            <option value="">Not assigned yet</option>
                            {(options.reviewers ?? []).map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
            </div>

            {/* Lifecycle & Deadlines Area */}
            <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
                <div className="text-xs font-bold uppercase tracking-wider text-blue-900">
                    Lifecycle & Review Deadlines
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Field label="Expiration Date" htmlFor={id('expires')} error={errors.expires_on} hint="Owners and reviewers receive automated renewal alerts before expiry.">
                        <input id={id('expires')} type="date" className={inputClass} value={data.expires_on} onChange={(e) => setData('expires_on', e.target.value)} />
                    </Field>

                    <Field label="Next Review Due" htmlFor={id('review')} error={errors.review_due_on} hint="Scheduled date for periodic compliance review.">
                        <input id={id('review')} type="date" className={inputClass} value={data.review_due_on} onChange={(e) => setData('review_due_on', e.target.value)} />
                    </Field>
                </div>
            </div>
        </div>
    );
}
