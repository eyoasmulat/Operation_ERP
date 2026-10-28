import { Field, inputClass } from '@/components/access/ui';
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
};

type Props = {
    data: DocumentFormData;
    setData: <K extends keyof DocumentFormData>(key: K, value: DocumentFormData[K]) => void;
    errors: Partial<Record<keyof DocumentFormData, string>>;
    options: FormOptions;
    /** Id prefix so two forms on one page never share ids. */
    idPrefix: string;
};

/** The metadata fields shared by the "new document" form and the "edit details" form. */
export default function DocumentFields({ data, setData, errors, options, idPrefix }: Props) {
    const id = (name: string) => `${idPrefix}-${name}`;

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <div className="md:col-span-2">
                <Field label="Title" htmlFor={id('title')} error={errors.title}>
                    <input id={id('title')} className={inputClass} value={data.title} onChange={(e) => setData('title', e.target.value)} required maxLength={255} />
                </Field>
            </div>

            <Field label="Document type" htmlFor={id('type')} error={errors.document_type} hint="Its code becomes part of the document number.">
                <select id={id('type')} className={inputClass} value={data.document_type} onChange={(e) => setData('document_type', e.target.value)} required>
                    <option value="">Choose a type</option>
                    {options.types.map((t) => (
                        <option key={t.id} value={t.slug}>
                            {t.name}
                        </option>
                    ))}
                </select>
            </Field>

            <Field label="Category" htmlFor={id('category')} error={errors.category}>
                <select id={id('category')} className={inputClass} value={data.category} onChange={(e) => setData('category', e.target.value)} required>
                    <option value="">Choose a category</option>
                    {options.categories.map((c) => (
                        <option key={c.id} value={c.name}>
                            {c.name}
                        </option>
                    ))}
                </select>
            </Field>

            <Field label="Document date" htmlFor={id('date')} error={errors.document_date}>
                <input id={id('date')} type="date" className={inputClass} value={data.document_date} onChange={(e) => setData('document_date', e.target.value)} />
            </Field>

            <Field label="Department" htmlFor={id('unit')} error={errors.organizational_unit_id} hint="People in this department can see the document if their access allows it.">
                <select id={id('unit')} className={inputClass} value={data.organizational_unit_id} onChange={(e) => setData('organizational_unit_id', e.target.value)}>
                    <option value="">No department (owner only)</option>
                    {options.units.map((u) => (
                        <option key={u.id} value={u.id}>
                            {u.name}
                        </option>
                    ))}
                </select>
            </Field>

            {options.canAssignOwner && (
                <Field label="Owner" htmlFor={id('owner')} error={errors.owner_id}>
                    <select id={id('owner')} className={inputClass} value={data.owner_id} onChange={(e) => setData('owner_id', e.target.value)}>
                        <option value="">Me</option>
                        {options.users.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}

            <Field label="Reviewer" htmlFor={id('reviewer')} error={errors.reviewer_user_id} hint="Needed to send the document for approval. Must hold the approval permission.">
                <select id={id('reviewer')} className={inputClass} value={data.reviewer_user_id} onChange={(e) => setData('reviewer_user_id', e.target.value)}>
                    <option value="">Not chosen yet</option>
                    {options.users.map((u) => (
                        <option key={u.id} value={u.id}>
                            {u.name}
                        </option>
                    ))}
                </select>
            </Field>

            <Field label="Access level" htmlFor={id('conf')} error={errors.confidentiality} hint="Confidential documents are limited to the owner and people with the confidential-documents permission.">
                <select id={id('conf')} className={inputClass} value={data.confidentiality} onChange={(e) => setData('confidentiality', e.target.value)}>
                    {options.confidentiality.map((c) => (
                        <option key={c} value={c}>
                            {c.charAt(0).toUpperCase() + c.slice(1)}
                        </option>
                    ))}
                </select>
            </Field>

            <Field label="Expires on" htmlFor={id('expires')} error={errors.expires_on} hint="Owners are warned before this date.">
                <input id={id('expires')} type="date" className={inputClass} value={data.expires_on} onChange={(e) => setData('expires_on', e.target.value)} />
            </Field>

            <Field label="Next review due" htmlFor={id('review')} error={errors.review_due_on}>
                <input id={id('review')} type="date" className={inputClass} value={data.review_due_on} onChange={(e) => setData('review_due_on', e.target.value)} />
            </Field>

            <div className="md:col-span-2">
                <Field label="Tags" htmlFor={id('tags')} error={errors.tags} hint="Separate with commas.">
                    <input id={id('tags')} className={inputClass} value={data.tags} onChange={(e) => setData('tags', e.target.value)} maxLength={500} />
                </Field>
            </div>

            <div className="md:col-span-2">
                <Field label="Description" htmlFor={id('desc')} error={errors.description}>
                    <textarea id={id('desc')} rows={3} className={`${inputClass} h-auto py-2.5`} value={data.description} onChange={(e) => setData('description', e.target.value)} maxLength={5000} />
                </Field>
            </div>
        </div>
    );
}
