import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Building2, CheckCircle2, Download, ExternalLink, FileText, Link2, Lock, Share2, Trash2, Upload, User, X } from 'lucide-react';
import { DragEvent, FormEvent, useEffect, useRef, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, formatDateTime, inputClass, primaryButton } from '../../components/access/ui';
import AuditHistory from '../../components/audit/audit-history';
import { SearchableSelect } from '../../components/common/searchable-select';
import DocumentFields, { type DocumentFormData } from '../../components/documents/document-fields';
import { Button } from '../../components/shadcn/button';
import type { FormOptions } from '../../types/documents';
import { formatSize, LINK_LABELS } from '../../types/documents';

type Doc = {
    id: number;
    number: string;
    title: string;
    description: string | null;
    type: string;
    type_name: string;
    category: string;
    tags: string[];
    status: string;
    status_label: string;
    confidentiality: string;
    document_date: string | null;
    expires_on: string | null;
    review_due_on: string | null;
    expired: boolean;
    owner: { id: number; name: string } | null;
    uploader: string | null;
    unit: { id: number; name: string } | null;
    reviewer: { id: number; name: string } | null;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
    current_version: number;
    url: string | null;
    filename: string | null;
    size: number;
    archived: boolean;
    editable: boolean;
    in_review: boolean;
};

type PageProps = {
    document: Doc;
    versions: { number: number; filename: string; size: number; checksum: string | null; note: string | null; by: string | null; at: string | null; current: boolean }[];
    links: { id: number; type: string; type_label?: string; label: string; href: string | null }[];
    transitions: { key: string; label: string; needs_approval: boolean; allowed: boolean; needs_reviewer: boolean }[];
    shares: { id: number; grantee: string; grantee_type: string; permission: string; expires_at: string | null }[];
    linkTypes: string[];
    linkTypeLabels?: Record<string, string>;
    can: { update: boolean; download: boolean; approve: boolean; share: boolean; delete: boolean; upload: boolean };
    form: FormOptions;
    maxKb: number;
    mimes: string[];
};

const statusTone = (status: string) => (status === 'approved' ? 'green' : status === 'rejected' ? 'red' : status === 'in_review' ? 'amber' : 'slate');

export default function DocumentShow() {
    const { document: doc, versions, links, transitions, shares, linkTypes, linkTypeLabels = {}, can, form: options, maxKb, mimes } = usePage<PageProps>().props;
    const typeLabel = (t: string) => linkTypeLabels[t] ?? LINK_LABELS[t] ?? t;
    const [editing, setEditing] = useState(false);
    const [draggingVersion, setDraggingVersion] = useState(false);
    const versionFileInputRef = useRef<HTMLInputElement | null>(null);

    const edit = useForm<DocumentFormData>({
        title: doc.title,
        description: doc.description ?? '',
        document_type: doc.type,
        category: doc.category,
        tags: doc.tags.join(', '),
        document_date: doc.document_date ?? '',
        confidentiality: doc.confidentiality,
        owner_id: doc.owner ? String(doc.owner.id) : '',
        organizational_unit_id: doc.unit ? String(doc.unit.id) : '',
        reviewer_user_id: doc.reviewer ? String(doc.reviewer.id) : '',
        expires_on: doc.expires_on ?? '',
        review_due_on: doc.review_due_on ?? '',
        url: doc.url ?? '',
    });

    const version = useForm<{ file: File | null; change_note: string }>({ file: null, change_note: '' });
    const move = useForm<{ status: string; note: string; reviewer_user_id: string }>({ status: '', note: '', reviewer_user_id: doc.reviewer ? String(doc.reviewer.id) : '' });
    const link = useForm({ linkable_type: linkTypes[0] ?? 'project', linkable_id: '' });
    const share = useForm({ grantee_type: 'user', grantee_id: '', permission: 'documents.view', expires_at: '' });
    const [linkQuery, setLinkQuery] = useState('');
    const [linkOptions, setLinkOptions] = useState<{ id: number; label: string }[]>([]);
    const [selectedLinkOption, setSelectedLinkOption] = useState<{ id: number; label: string } | null>(null);
    const [linkOptionsLoading, setLinkOptionsLoading] = useState(false);

    useEffect(() => {
        if (!can.update || doc.archived) {
            return;
        }

        let cancelled = false;
        setLinkOptionsLoading(true);

        const timer = window.setTimeout(() => {
            const params = new URLSearchParams({ type: link.data.linkable_type, q: linkQuery.trim() });
            fetch(`/documents/linkable-search?${params}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(async (response) => {
                    const json = (await response.json().catch(() => ({}))) as { data?: { id: number; label: string }[] };
                    if (!cancelled) {
                        setLinkOptions(response.ok && Array.isArray(json.data) ? json.data : []);
                    }
                })
                .finally(() => {
                    if (!cancelled) {
                        setLinkOptionsLoading(false);
                    }
                });
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [can.update, doc.archived, link.data.linkable_type, linkQuery]);

    const submitEdit = (e: FormEvent) => {
        e.preventDefault();
        edit.put(`/documents/${doc.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    const clearVersionFile = () => {
        version.setData('file', null);
        if (versionFileInputRef.current) {
            versionFileInputRef.current.value = '';
        }
    };

    const handleVersionDrop = (e: DragEvent<HTMLLabelElement>) => {
        e.preventDefault();
        setDraggingVersion(false);
        const dropped = e.dataTransfer.files?.[0] ?? null;
        if (dropped) {
            version.setData('file', dropped);
        }
    };

    const submitVersion = (e: FormEvent) => {
        e.preventDefault();
        if (!version.data.file) {
            return;
        }
        version.post(`/documents/${doc.id}/versions`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                version.reset();
                if (versionFileInputRef.current) {
                    versionFileInputRef.current.value = '';
                }
            },
        });
    };

    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);

    const submitMove = (status: string) => {
        const targetLabel = transitions.find((t) => t.key === status)?.label ?? status;
        move.transform((data) => ({ ...data, status }));
        move.post(`/documents/${doc.id}/status`, {
            preserveScroll: true,
            onSuccess: () => {
                move.setData('note', '');
                setJustUpdatedStatus(targetLabel);
                setTimeout(() => setJustUpdatedStatus(null), 6000);
            },
        });
    };

    const editErrors = edit.errors as Record<string, string>;

    return (
        <AccessShell
            title={doc.title}
            description={doc.url ? `${doc.number} · Link` : `${doc.number} · version ${doc.current_version}`}
            actions={
                <>
                    {can.download && doc.url && (
                        <Button asChild>
                            <a href={`/documents/${doc.id}/download`} target="_blank" rel="noopener noreferrer">
                                <Download /> Open link
                            </a>
                        </Button>
                    )}
                    {can.download && !doc.url && (
                        <Button asChild>
                            <a href={`/documents/${doc.id}/download`}>
                                <Download /> Download v{doc.current_version}
                            </a>
                        </Button>
                    )}
                    {can.update && !doc.archived && (
                        <Button variant="outline" onClick={() => setEditing((v) => !v)}>
                            {editing ? 'Close editing' : 'Edit details'}
                        </Button>
                    )}
                    {can.delete && !doc.archived && (
                        <Button variant="outline" onClick={() => window.confirm('Archive this document? Every version and file is kept.') && router.delete(`/documents/${doc.id}`)}>
                            Archive
                        </Button>
                    )}
                    {can.delete && doc.archived && <Button onClick={() => router.post(`/documents/${doc.id}/restore`)}>Restore</Button>}
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-2">
                <Badge tone={statusTone(doc.status)}>{doc.status_label}</Badge>
                {doc.archived && <Badge tone="slate">Archived</Badge>}
                {doc.confidentiality === 'confidential' && (
                    <Badge tone="amber">
                        <Lock className="size-3" /> Confidential
                    </Badge>
                )}
                {doc.expired && <Badge tone="red">Expired</Badge>}
            </div>

            {editing && (
                <Card title="Edit details" description={doc.in_review ? 'This document is in review. Withdraw it from review to change it.' : undefined}>
                    <form onSubmit={submitEdit} className="space-y-4">
                        <DocumentFields data={edit.data} setData={edit.setData} errors={editErrors} options={options} idPrefix="edit" link={doc.url !== null} />
                        <button type="submit" className={primaryButton} disabled={edit.processing}>
                            Save details
                        </button>
                    </form>
                </Card>
            )}

            <Card title="Details">
                <dl className="grid gap-x-8 gap-y-3 text-sm md:grid-cols-3">
                    {[
                        ['Type', doc.type_name],
                        ['Category', doc.category],
                        ['Document date', doc.document_date ?? '—'],
                        ['Owner', doc.owner?.name ?? '—'],
                        ['Department', doc.unit?.name ?? '—'],
                        ['Reviewer', doc.reviewer?.name ?? '—'],
                        ['Expires on', doc.expires_on ?? '—'],
                        ['Next review', doc.review_due_on ?? '—'],
                        doc.url ? ['Link', doc.url] : ['File', `${doc.filename ?? ''} · ${formatSize(doc.size)}`],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs font-semibold text-muted-foreground uppercase">{label}</dt>
                            <dd className="mt-0.5 font-medium">
                                {label === 'Link' ? (
                                    <a href={String(value)} target="_blank" rel="noopener noreferrer" className="text-primary hover:underline break-all">
                                        {String(value)}
                                    </a>
                                ) : (
                                    value
                                )}
                            </dd>
                        </div>
                    ))}
                </dl>
                {doc.tags.length > 0 && <p className="mt-4 text-xs text-muted-foreground">Tags: {doc.tags.join(', ')}</p>}
                {doc.description && <p className="mt-4 text-sm whitespace-pre-line">{doc.description}</p>}
                {doc.decided_at && (
                    <p className="mt-4 rounded-lg bg-muted p-3 text-sm">
                        {doc.status_label} by {doc.decided_by} on {formatDateTime(doc.decided_at)}.{doc.decision_note ? ` Note: ${doc.decision_note}` : ''}
                    </p>
                )}
            </Card>

            {transitions.length > 0 && (
                <Card title="Review and approval" description="Send the document for review, then the reviewer approves or rejects it. Uploading a new version of an approved document returns it to draft.">
                    <div className="space-y-3">
                        {justUpdatedStatus && (
                            <div className="flex items-center gap-2.5 rounded-xl border border-emerald-600/25 bg-emerald-500/10 p-3 text-sm font-semibold text-emerald-800 dark:text-emerald-400 animate-in fade-in slide-in-from-top-1" role="status">
                                <CheckCircle2 className="size-4.5 shrink-0 text-emerald-600" />
                                <span>Status successfully updated to &ldquo;{justUpdatedStatus}&rdquo;!</span>
                            </div>
                        )}
                        {transitions.some((t) => t.needs_reviewer) && !doc.reviewer && (
                            <Field label="Reviewer" htmlFor="move-reviewer" error={(move.errors as Record<string, string>).reviewer_user_id}>
                                <SearchableSelect
                                    id="move-reviewer"
                                    options={(options.reviewers ?? []).map((u) => ({ value: String(u.id), label: u.name }))}
                                    value={move.data.reviewer_user_id}
                                    onChange={(val) => move.setData('reviewer_user_id', val)}
                                    placeholder="Choose a reviewer"
                                    searchPlaceholder="Search people…"
                                    clearable
                                    hasError={Boolean((move.errors as Record<string, string>).reviewer_user_id)}
                                />
                            </Field>
                        )}
                        <Field label="Note" htmlFor="move-note" error={(move.errors as Record<string, string>).note ?? (move.errors as Record<string, string>).status} hint="Required when rejecting.">
                            <input id="move-note" className={inputClass} value={move.data.note} onChange={(e) => move.setData('note', e.target.value)} maxLength={2000} />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            {transitions.map((t) => (
                                <Button key={t.key} variant={t.key === 'approved' ? 'default' : 'outline'} disabled={!t.allowed || move.processing} title={!t.allowed ? 'You do not have permission for this step' : undefined} onClick={() => submitMove(t.key)}>
                                    {t.key === 'in_review' ? 'Send for review' : t.key === 'draft' ? 'Return to draft' : t.label}
                                </Button>
                            ))}
                        </div>
                    </div>
                </Card>
            )}

            {!doc.url && (
                <Card title="Versions" description="Every upload is kept. The current version is what people download by default.">
                    <ul className="space-y-2">
                        {versions.map((v) => (
                            <li
                                key={v.number}
                                className={`flex flex-wrap items-start justify-between gap-4 rounded-xl border px-4 py-3 transition-colors ${
                                    v.current ? 'border-primary/25 bg-primary/[0.03]' : 'border-border/70 bg-card hover:bg-muted/30'
                                }`}
                            >
                                <div className="flex min-w-0 flex-1 items-start gap-3">
                                    <span
                                        className={`mt-0.5 inline-flex shrink-0 items-center justify-center rounded-md px-2 py-0.5 font-mono text-xs font-bold ${
                                            v.current ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'
                                        }`}
                                    >
                                        v{v.number}
                                    </span>
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="truncate text-sm font-semibold text-foreground">{v.filename}</span>
                                            {v.current && <Badge tone="green">Current</Badge>}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {formatSize(v.size)} · Uploaded by <span className="font-medium text-foreground/80">{v.by ?? 'Unknown'}</span> · {formatDateTime(v.at)}
                                        </p>
                                        {v.note && (
                                            <p className="mt-1.5 rounded-lg border border-border/60 bg-muted/40 px-2.5 py-1.5 text-xs text-foreground/80">
                                                {v.note}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                {can.download && (
                                    <Button variant="outline" size="sm" asChild className="shrink-0">
                                        <a href={`/documents/${doc.id}/download?version=${v.number}`}>
                                            <Download className="size-3.5" />
                                            Download
                                        </a>
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>

                    {can.update && !doc.archived && !doc.in_review && (
                        <form onSubmit={submitVersion} className="mt-5 space-y-4 rounded-xl border border-dashed border-border bg-muted/25 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 className="text-xs font-bold tracking-[0.06em] text-foreground uppercase">Upload a new version</h4>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Max {formatSize(maxKb * 1024)} · {mimes.map((m) => m.toUpperCase()).join(', ')}
                                    </p>
                                </div>
                                {doc.status === 'approved' && (
                                    <span className="inline-flex items-center gap-1.5 rounded-lg border border-amber-500/30 bg-amber-500/10 px-2.5 py-1 text-xs font-medium text-amber-800 dark:text-amber-300">
                                        <AlertTriangle className="size-3.5 shrink-0" />
                                        Uploading returns this approved document to draft
                                    </span>
                                )}
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                <Field label="File" htmlFor="ver-file" error={(version.errors as Record<string, string>).file}>
                                    <input
                                        ref={versionFileInputRef}
                                        id="ver-file"
                                        type="file"
                                        className="sr-only"
                                        accept={mimes.map((m) => `.${m}`).join(',')}
                                        onChange={(e) => version.setData('file', e.target.files?.[0] ?? null)}
                                    />
                                    {version.data.file ? (
                                        <div className="flex h-10 items-center justify-between gap-2 rounded-lg border border-primary/30 bg-background px-3 text-sm">
                                            <div className="flex min-w-0 items-center gap-2">
                                                <FileText className="size-4 shrink-0 text-primary" />
                                                <span className="truncate font-medium text-foreground">{version.data.file.name}</span>
                                                <span className="shrink-0 text-xs text-muted-foreground">({formatSize(version.data.file.size)})</span>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={clearVersionFile}
                                                className="rounded p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                aria-label="Remove selected file"
                                            >
                                                <X className="size-3.5" />
                                            </button>
                                        </div>
                                    ) : (
                                        <label
                                            htmlFor="ver-file"
                                            onDragOver={(e) => {
                                                e.preventDefault();
                                                setDraggingVersion(true);
                                            }}
                                            onDragLeave={() => setDraggingVersion(false)}
                                            onDrop={handleVersionDrop}
                                            className={`flex h-10 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed px-3 text-sm transition-colors ${
                                                draggingVersion
                                                    ? 'border-primary bg-primary/10 text-primary'
                                                    : 'border-border bg-background text-muted-foreground hover:border-primary/50 hover:text-foreground'
                                            }`}
                                        >
                                            <Upload className="size-4 shrink-0" />
                                            <span>
                                                <span className="font-semibold text-primary">Choose a file</span> or drag and drop
                                            </span>
                                        </label>
                                    )}
                                </Field>

                                <Field label="What changed" htmlFor="ver-note" error={(version.errors as Record<string, string>).change_note}>
                                    <input
                                        id="ver-note"
                                        className={inputClass}
                                        value={version.data.change_note}
                                        onChange={(e) => version.setData('change_note', e.target.value)}
                                        placeholder="Describe what changed or why this version is being uploaded…"
                                        maxLength={1000}
                                    />
                                </Field>
                            </div>

                            <div className="flex justify-end">
                                <Button type="submit" disabled={version.processing || !version.data.file}>
                                    <Upload className="size-4" />
                                    {version.processing ? 'Uploading…' : 'Upload version'}
                                </Button>
                            </div>
                        </form>
                    )}
                </Card>
            )}

            <Card title="Linked records" description="Where this document is used. Linking does not give anyone extra access to the document.">
                {links.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground">
                        Not linked to any project, task, ticket, or employee yet.
                    </div>
                ) : (
                    <ul className="space-y-2">
                        {links.map((l) => (
                            <li
                                key={l.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border/70 bg-card px-4 py-2.5 text-sm transition-colors hover:bg-muted/30"
                            >
                                <div className="flex min-w-0 flex-1 items-center gap-2.5">
                                    <Link2 className="size-4 shrink-0 text-muted-foreground" aria-hidden />
                                    <span className="inline-flex shrink-0 items-center rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {l.type_label ?? typeLabel(l.type)}
                                    </span>
                                    {l.href ? (
                                        <Link href={l.href} className="inline-flex min-w-0 items-center gap-1.5 font-medium text-foreground transition-colors hover:text-primary">
                                            <span className="truncate">{l.label}</span>
                                            <ExternalLink className="size-3.5 shrink-0 opacity-60" />
                                        </Link>
                                    ) : (
                                        <span className="truncate text-muted-foreground">{l.label}</span>
                                    )}
                                </div>
                                {can.update && !doc.archived && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                        onClick={() => router.delete(`/documents/${doc.id}/links/${l.id}`, { preserveScroll: true })}
                                    >
                                        <Trash2 className="size-3.5" />
                                        Remove
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {can.update && !doc.archived && (
                    <form
                        className="mt-5 space-y-4 rounded-xl border border-dashed border-border bg-muted/25 p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            link.post(`/documents/${doc.id}/links`, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    link.setData('linkable_id', '');
                                    setSelectedLinkOption(null);
                                    setLinkQuery('');
                                },
                            });
                        }}
                    >
                        <h4 className="text-xs font-bold tracking-[0.06em] text-foreground uppercase">Link a record</h4>
                        <div className="grid gap-3 md:grid-cols-[220px_1fr_auto] md:items-end">
                            <Field label="Link to" htmlFor="link-type" error={(link.errors as Record<string, string>).linkable_type}>
                                <select
                                    id="link-type"
                                    className={inputClass}
                                    value={link.data.linkable_type}
                                    onChange={(e) => {
                                        link.setData((current) => ({ ...current, linkable_type: e.target.value, linkable_id: '' }));
                                        setSelectedLinkOption(null);
                                        setLinkQuery('');
                                    }}
                                >
                                    {linkTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {typeLabel(t)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Record" htmlFor="link-id" error={(link.errors as Record<string, string>).linkable_id}>
                                <SearchableSelect
                                    id="link-id"
                                    options={(() => {
                                        const mapped = linkOptions.map((option) => ({
                                            value: String(option.id),
                                            label: option.label,
                                        }));
                                        if (
                                            selectedLinkOption &&
                                            String(selectedLinkOption.id) === link.data.linkable_id &&
                                            !mapped.some((o) => o.value === String(selectedLinkOption.id))
                                        ) {
                                            return [{ value: String(selectedLinkOption.id), label: selectedLinkOption.label }, ...mapped];
                                        }
                                        return mapped;
                                    })()}
                                    value={link.data.linkable_id}
                                    onChange={(val) => {
                                        link.setData('linkable_id', val);
                                        const found = linkOptions.find((option) => String(option.id) === val) ?? null;
                                        setSelectedLinkOption(val ? found : null);
                                    }}
                                    onSearchChange={setLinkQuery}
                                    loading={linkOptionsLoading}
                                    placeholder={`Choose a ${typeLabel(link.data.linkable_type).toLowerCase()}…`}
                                    searchPlaceholder="Search by name or number…"
                                    emptyText="No matching records found"
                                    clearable
                                    hasError={Boolean((link.errors as Record<string, string>).linkable_id)}
                                />
                            </Field>
                            <Button type="submit" className="h-10" disabled={link.processing || link.data.linkable_id === ''}>
                                <Link2 className="size-4" />
                                {link.processing ? 'Linking…' : 'Link record'}
                            </Button>
                        </div>
                    </form>
                )}
            </Card>

            {can.share && (
                <Card title="Sharing" description="Give one person or department access to this document only. It does not open anything else.">
                    {shares.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground">
                            Not explicitly shared with any person or department.
                        </div>
                    ) : (
                        <ul className="space-y-2">
                            {shares.map((s) => {
                                const isDepartment = s.grantee_type === 'Department' || s.grantee_type === 'organizational_unit';
                                const canDownloadShare = s.permission === 'View and download' || s.permission === 'documents.download';

                                return (
                                    <li
                                        key={s.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border/70 bg-card px-4 py-2.5 text-sm transition-colors hover:bg-muted/30"
                                    >
                                        <div className="flex min-w-0 flex-1 items-center gap-3">
                                            <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                                {isDepartment ? <Building2 className="size-4" /> : <User className="size-4" />}
                                            </span>
                                            <div className="min-w-0 space-y-0.5">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="truncate font-semibold text-foreground">{s.grantee}</span>
                                                    <Badge tone="slate">{canDownloadShare ? 'View & download' : 'View only'}</Badge>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {isDepartment ? 'Department' : 'Person'}
                                                    {s.expires_at ? ` · Expires ${formatDateTime(s.expires_at)}` : ' · No expiration'}
                                                </p>
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            onClick={() => router.post(`/documents/${doc.id}/shares/${s.id}/revoke`, {}, { preserveScroll: true })}
                                        >
                                            <Trash2 className="size-3.5" />
                                            Revoke
                                        </Button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <form
                        className="mt-5 space-y-4 rounded-xl border border-dashed border-border bg-muted/25 p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!share.data.grantee_id) {
                                share.setError('grantee_id', 'Choose who to share with.');
                                return;
                            }
                            share.post(`/documents/${doc.id}/shares`, { preserveScroll: true, onSuccess: () => share.reset('grantee_id', 'expires_at') });
                        }}
                    >
                        <h4 className="text-xs font-bold tracking-[0.06em] text-foreground uppercase">Share access</h4>
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                            <Field label="Share with" htmlFor="share-type">
                                <select id="share-type" className={inputClass} value={share.data.grantee_type} onChange={(e) => share.setData((d) => ({ ...d, grantee_type: e.target.value, grantee_id: '' }))}>
                                    <option value="user">A person</option>
                                    <option value="organizational_unit">A department</option>
                                </select>
                            </Field>
                            <Field label="Who" htmlFor="share-who" error={(share.errors as Record<string, string>).grantee_id ?? (share.errors as Record<string, string>).share}>
                                <SearchableSelect
                                    id="share-who"
                                    options={(share.data.grantee_type === 'user' ? options.users : options.units).map((o) => ({
                                        value: String(o.id),
                                        label: o.name,
                                    }))}
                                    value={share.data.grantee_id}
                                    onChange={(val) => share.setData('grantee_id', val)}
                                    placeholder="Choose…"
                                    searchPlaceholder={share.data.grantee_type === 'user' ? 'Search people…' : 'Search departments…'}
                                    hasError={Boolean((share.errors as Record<string, string>).grantee_id)}
                                />
                            </Field>
                            <Field label="Allow" htmlFor="share-perm">
                                <select id="share-perm" className={inputClass} value={share.data.permission} onChange={(e) => share.setData('permission', e.target.value)}>
                                    <option value="documents.view">View only</option>
                                    <option value="documents.download">View and download</option>
                                </select>
                            </Field>
                            <Field label="Until (optional)" htmlFor="share-until" error={(share.errors as Record<string, string>).expires_at}>
                                <input id="share-until" type="datetime-local" className={inputClass} value={share.data.expires_at} onChange={(e) => share.setData('expires_at', e.target.value)} />
                            </Field>
                        </div>
                        <div className="flex justify-end">
                            <Button type="submit" disabled={share.processing || !share.data.grantee_id}>
                                <Share2 className="size-4" />
                                {share.processing ? 'Sharing…' : 'Share document'}
                            </Button>
                        </div>
                    </form>
                </Card>
            )}

            <AuditHistory type="business_document" id={doc.id} />
        </AccessShell>
    );
}
