import { FormEvent, useEffect, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import {
    Calendar,
    Check,
    Clock,
    FileText,
    FolderKanban,
    Hash,
    Link2,
    Lock,
    Shield,
    ShieldCheck,
    Sparkles,
    Tag,
    UploadCloud,
    X,
} from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '../../components/access/ui';
import FormField from '../../components/ui/form-field';
import type { FormOptions } from '../../types/documents';
import { LINK_LABELS } from '../../types/documents';

type PageProps = FormOptions & {
    reviewers?: { id: number; name: string }[];
    defaults: { organizational_unit_id: number | null; document_date: string };
    link: { type: string; id: number; label: string } | null;
    numberPreview: string;
};

type ConfidentialityTheme = {
    title: string;
    description: string;
    active: string;
    idle: string;
    badge: string;
    dot: string;
};

const confidentialityThemes: Record<string, ConfidentialityTheme> = {
    internal: {
        title: 'Internal Access',
        description: 'Standard company access for employees within authorized department scopes.',
        active: 'border-blue-500 bg-blue-50/80 text-blue-900 ring-2 ring-blue-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-blue-300 hover:bg-blue-50/30',
        badge: 'bg-blue-100 text-blue-800',
        dot: 'bg-blue-500',
    },
    confidential: {
        title: 'Confidential Clearance',
        description: 'Restricted strictly to the document owner and personnel holding confidential clearance.',
        active: 'border-amber-500 bg-amber-50/80 text-amber-900 ring-2 ring-amber-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-amber-300 hover:bg-amber-50/30',
        badge: 'bg-amber-100 text-amber-800',
        dot: 'bg-amber-500',
    },
};

export default function DocumentCreate() {
    const props = usePage<PageProps>().props;
    const [preview, setPreview] = useState(props.numberPreview);

    const form = useForm<{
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
        file: File | null;
        url: string;
        links: { type: string; id: number }[];
    }>({
        title: '',
        description: '',
        document_type: props.types[0]?.slug ?? '',
        category: props.categories[0]?.name ?? '',
        tags: '',
        document_date: props.defaults.document_date,
        confidentiality: 'internal',
        owner_id: '',
        organizational_unit_id: props.defaults.organizational_unit_id === null ? '' : String(props.defaults.organizational_unit_id),
        reviewer_user_id: '',
        expires_on: '',
        review_due_on: '',
        file: null,
        url: '',
        links: props.link ? [{ type: props.link.type, id: props.link.id }] : [],
    });
    const [kind, setKind] = useState<'file' | 'link'>('file');

    // The number shown here is a preview; the official one is sequence-locked when the document is saved.
    useEffect(() => {
        if (form.data.document_type === '') {
            return;
        }

        fetch(`/documents/number-preview?type=${encodeURIComponent(form.data.document_type)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((json: { number: string } | null) => json && setPreview(json.number))
            .catch(() => undefined);
    }, [form.data.document_type]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/documents', { forceFormData: true });
    };

    const errors = form.errors as Record<string, string>;

    const kindButton = (active: boolean) =>
        `inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition ${
            active ? 'bg-primary text-primary-foreground shadow-sm' : 'border border-border bg-card text-muted-foreground hover:text-foreground'
        }`;

    return (
        <AccessShell title="New document" hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Documents', href: '/documents' },
                    { label: 'New document' },
                ]}
                title="Upload & Register Document"
                description="Attach a file payload or store a link, assign taxonomy classification, and establish governance, clearance, and compliance retention dates."
                onSubmit={submit}
                errors={errors}
                cancelHref="/documents"
                submitLabel={form.processing ? (kind === 'link' ? 'Saving…' : 'Uploading…') : 'Create document'}
                processing={form.processing}
            >
                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 01: FILE PAYLOAD & SEQUENCE IDENTIFIER                       */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="01 · Payload & Document Sequence"
                    description="Upload the master file or store a link, and review the automatic sequence tracking number."
                    icon={<span className="font-mono text-xs font-black">01</span>}
                >
                    <div className="space-y-6">
                        {/* Sequence Preview Box */}
                        <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-3">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                <Hash className="size-3.5 text-primary" />
                                <span>Document Tracking Number (Preview)</span>
                            </div>

                            <div className="flex flex-wrap items-center gap-3">
                                <div className="flex h-11 items-center rounded-xl border border-dashed border-primary/40 bg-card px-4 font-mono text-base font-bold text-foreground tracking-wide shadow-xs">
                                    {preview}
                                </div>
                                <span className="inline-flex items-center gap-1 rounded-md bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary">
                                    <Sparkles className="size-3" /> Auto-Sequenced
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground leading-relaxed">
                                Generated dynamically from company taxonomy code, document type, and filing period. The official number is permanently locked upon creation.
                            </p>
                        </div>

                        {/* Payload Box: an uploaded file or an external link */}
                        <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-900">
                                <UploadCloud className="size-3.5" />
                                <span>Document Payload</span>
                            </div>

                            <div className="flex flex-wrap gap-2" role="group" aria-label="Document payload">
                                <button type="button" aria-pressed={kind === 'file'} className={kindButton(kind === 'file')} onClick={() => { setKind('file'); form.setData('url', ''); }}>
                                    <UploadCloud className="size-3.5" /> Upload a file
                                </button>
                                <button type="button" aria-pressed={kind === 'link'} className={kindButton(kind === 'link')} onClick={() => { setKind('link'); form.setData('file', null); }}>
                                    <Link2 className="size-3.5" /> Store a link
                                </button>
                            </div>

                            {kind === 'file' ? (
                                <FormField
                                    label="Select Document File"
                                    htmlFor="doc-file"
                                    error={errors.file}
                                    hint={`Allowed formats: ${props.mimes.map((m) => m.toUpperCase()).join(', ')} · Maximum file size: ${Math.round(props.maxKb / 1024)} MB. Securely encrypted and stored privately.`}
                                    required
                                >
                                    <input
                                        id="doc-file"
                                        type="file"
                                        required
                                        accept={props.mimes.map((m) => `.${m}`).join(',')}
                                        className={`${inputClass} file:mr-3 file:h-full file:py-0 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primary file:text-primary-foreground hover:file:opacity-90`}
                                        onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                                    />
                                </FormField>
                            ) : (
                                <FormField
                                    label="Link URL"
                                    htmlFor="doc-url"
                                    error={errors.url}
                                    hint="Only http(s) addresses are stored. The document page and its download button open this link."
                                    required
                                >
                                    <input
                                        id="doc-url"
                                        type="url"
                                        required
                                        placeholder="https://example.com/document"
                                        className={inputClass}
                                        value={form.data.url}
                                        onChange={(e) => form.setData('url', e.target.value)}
                                    />
                                </FormField>
                            )}
                        </div>

                        {/* Linked Context Box */}
                        {form.data.links.length > 0 && props.link && (
                            <div className="rounded-2xl border border-border/80 bg-card p-4 flex items-center justify-between gap-3 shadow-xs">
                                <div className="flex items-center gap-2.5">
                                    <div className="rounded-lg bg-primary/10 p-2 text-primary">
                                        <Link2 className="size-4" />
                                    </div>
                                    <div>
                                        <div className="text-xs font-bold text-foreground">
                                            Linked to {LINK_LABELS[props.link.type] ?? props.link.type}
                                        </div>
                                        <div className="text-xs text-muted-foreground">{props.link.label}</div>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    className="inline-flex items-center gap-1 rounded-lg border border-border px-2.5 py-1 text-xs font-medium text-muted-foreground hover:bg-muted hover:text-foreground transition-all"
                                    onClick={() => form.setData('links', [])}
                                >
                                    <X className="size-3.5" />
                                    <span>Detach Link</span>
                                </button>
                            </div>
                        )}
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 02: CLASSIFICATION & TAXONOMY                                */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="02 · Classification & Taxonomy"
                    description="Specify the document type, organizational category, title, and descriptive metadata."
                    icon={<span className="font-mono text-xs font-black">02</span>}
                >
                    <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-4">
                        <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                            <Tag className="size-3.5" />
                            <span>Document Identification & Metadata</span>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Document Title"
                                htmlFor="title"
                                error={errors.title}
                                hint="Formal title identifying this record across audits and reports."
                                required
                                className="sm:col-span-2"
                            >
                                <input
                                    id="title"
                                    className={`${inputClass} font-medium`}
                                    placeholder="e.g. FY26 Master Services Agreement - Acme Corp"
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                            </Field>

                            <Field
                                label="Document Type"
                                htmlFor="document_type"
                                error={errors.document_type}
                                hint="Type code determines the document sequence number."
                                required
                            >
                                <select
                                    id="document_type"
                                    className={selectClass}
                                    value={form.data.document_type}
                                    onChange={(e) => form.setData('document_type', e.target.value)}
                                    required
                                >
                                    <option value="">Choose a type…</option>
                                    {props.types.map((t) => (
                                        <option key={t.id} value={t.slug}>
                                            {t.name} ({t.slug.toUpperCase()})
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Taxonomy Category"
                                htmlFor="category"
                                error={errors.category}
                                hint="Operational folder / functional group."
                                required
                            >
                                <select
                                    id="category"
                                    className={selectClass}
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                    required
                                >
                                    <option value="">Choose a category…</option>
                                    {props.categories.map((c) => (
                                        <option key={c.id} value={c.name}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Document Date"
                                htmlFor="document_date"
                                error={errors.document_date}
                                hint="Effective or execution signing date."
                            >
                                <input
                                    id="document_date"
                                    type="date"
                                    className={inputClass}
                                    value={form.data.document_date}
                                    onChange={(e) => form.setData('document_date', e.target.value)}
                                />
                            </Field>

                            <Field
                                label="Search Keywords / Tags"
                                htmlFor="tags"
                                error={errors.tags}
                                hint="Comma-separated keywords for instant search indexing."
                            >
                                <input
                                    id="tags"
                                    className={inputClass}
                                    placeholder="e.g. contract, legal, vendor, 2026"
                                    value={form.data.tags}
                                    onChange={(e) => form.setData('tags', e.target.value)}
                                    maxLength={500}
                                />
                            </Field>

                            <Field
                                label="Detailed Description & Context"
                                htmlFor="description"
                                error={errors.description}
                                hint="Provide background notes, key obligations, or reference context."
                                className="sm:col-span-2"
                            >
                                <textarea
                                    id="description"
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Outline the scope, background summary, or administrative notes for this document…"
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    maxLength={5000}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 03: GOVERNANCE, CONFIDENTIALITY & ACCESS                     */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="03 · Governance, Clearance & Ownership"
                    description="Set security clearance levels, assign department ownership, and establish approval responsibility."
                    icon={<span className="font-mono text-xs font-black">03</span>}
                >
                    <div className="space-y-6">
                        {/* Confidentiality Selection Tiles */}
                        <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-4">
                            <label className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                Security Clearance & Access Level
                            </label>

                            <div className="grid gap-3 sm:grid-cols-2">
                                {props.confidentiality.map((level) => {
                                    const theme = confidentialityThemes[level] ?? {
                                        title: level.charAt(0).toUpperCase() + level.slice(1),
                                        description: 'Access governed by standard organizational security policies.',
                                        active: 'border-primary bg-primary/5 text-primary ring-2 ring-primary/20',
                                        idle: 'border-border bg-card text-muted-foreground hover:bg-muted/40',
                                        badge: 'bg-muted text-foreground',
                                        dot: 'bg-primary',
                                    };
                                    const selected = form.data.confidentiality === level;

                                    return (
                                        <button
                                            key={level}
                                            type="button"
                                            onClick={() => form.setData('confidentiality', level)}
                                            className={`flex cursor-pointer flex-col rounded-2xl border p-4 text-left transition-all ${selected ? theme.active : theme.idle
                                                }`}
                                        >
                                            <div className="flex items-center justify-between">
                                                <div className="flex items-center gap-2">
                                                    <span className={`size-2 rounded-full ${theme.dot}`} />
                                                    <span className="font-bold text-sm text-foreground">{theme.title}</span>
                                                </div>
                                                {selected && <Check className="size-4 stroke-[2.5] text-primary" />}
                                            </div>
                                            <p className="mt-2 text-xs leading-relaxed text-muted-foreground">{theme.description}</p>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Ownership & Department Context Well */}
                        <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-4">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                <ShieldCheck className="size-3.5 text-primary" />
                                <span>Custodianship & Review Gate</span>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Department / Unit"
                                    htmlFor="organizational_unit_id"
                                    error={errors.organizational_unit_id}
                                    hint="People in this department can view the document according to their role scope."
                                >
                                    <select
                                        id="organizational_unit_id"
                                        className={selectClass}
                                        value={form.data.organizational_unit_id}
                                        onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                    >
                                        <option value="">No department (Owner only)</option>
                                        {props.units.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>

                                {props.canAssignOwner ? (
                                    <Field
                                        label="Document Owner"
                                        htmlFor="owner_id"
                                        error={errors.owner_id}
                                        hint="Primary accountable custodian for this document."
                                    >
                                        <select
                                            id="owner_id"
                                            className={selectClass}
                                            value={form.data.owner_id}
                                            onChange={(e) => form.setData('owner_id', e.target.value)}
                                        >
                                            <option value="">Me (Current User)</option>
                                            {props.users.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                ) : (
                                    <Field label="Document Owner" htmlFor="owner_id_display" hint="Primary accountable custodian.">
                                        <div className="flex h-10 items-center rounded-xl border border-border bg-muted/40 px-3.5 text-sm font-medium text-foreground">
                                            Current User (Automatic)
                                        </div>
                                    </Field>
                                )}

                                <Field
                                    label="Reviewer / Approver"
                                    htmlFor="reviewer_user_id"
                                    error={errors.reviewer_user_id}
                                    hint="Required to review and approve publication. Must hold document approval permissions."
                                    className="sm:col-span-2"
                                >
                                    <select
                                        id="reviewer_user_id"
                                        className={selectClass}
                                        value={form.data.reviewer_user_id}
                                        onChange={(e) => form.setData('reviewer_user_id', e.target.value)}
                                    >
                                        <option value="">Not chosen yet</option>
                                        {(props.reviewers ?? props.users).map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            </div>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 04: LIFECYCLE & RETENTION DEADLINES                          */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="04 · Lifecycle, Compliance & Retention"
                    description="Schedule expiry notifications and periodic governance review deadlines."
                    icon={<span className="font-mono text-xs font-black">04</span>}
                >
                    <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-4">
                        <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                            <Calendar className="size-3.5" />
                            <span>Compliance Schedule</span>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Expiration Date"
                                htmlFor="expires_on"
                                error={errors.expires_on}
                                hint="Record expiration date. Owners receive alerts 30 days prior to expiry."
                            >
                                <input
                                    id="expires_on"
                                    type="date"
                                    min={form.data.document_date || undefined}
                                    className={inputClass}
                                    value={form.data.expires_on}
                                    onChange={(e) => form.setData('expires_on', e.target.value)}
                                />
                            </Field>

                            <Field
                                label="Next Review Due"
                                htmlFor="review_due_on"
                                error={errors.review_due_on}
                                hint="Scheduled calendar date for periodic policy/content review."
                            >
                                <input
                                    id="review_due_on"
                                    type="date"
                                    min={form.data.document_date || undefined}
                                    className={inputClass}
                                    value={form.data.review_due_on}
                                    onChange={(e) => form.setData('review_due_on', e.target.value)}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
