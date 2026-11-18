import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Download, Link2, Lock } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Field, formatDateTime, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import AuditHistory from '@/components/audit/audit-history';
import { SearchableSelect } from '@/components/common/searchable-select';
import DocumentFields, { type DocumentFormData } from '@/components/documents/document-fields';
import { Button } from '@/components/shadcn/button';
import type { FormOptions } from '@/types/documents';
import { formatSize, LINK_LABELS } from '@/types/documents';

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
    links: { id: number; type: string; label: string; href: string | null }[];
    transitions: { key: string; label: string; needs_approval: boolean; allowed: boolean; needs_reviewer: boolean }[];
    shares: { id: number; grantee: string; grantee_type: string; permission: string; expires_at: string | null }[];
    linkTypes: string[];
    can: { update: boolean; download: boolean; approve: boolean; share: boolean; delete: boolean; upload: boolean };
    form: FormOptions;
    maxKb: number;
    mimes: string[];
};

const statusTone = (status: string) => (status === 'approved' ? 'green' : status === 'rejected' ? 'red' : status === 'in_review' ? 'amber' : 'slate');

export default function DocumentShow() {
    const { document: doc, versions, links, transitions, shares, linkTypes, can, form: options, mimes } = usePage<PageProps>().props;
    const [editing, setEditing] = useState(false);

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

    const submitVersion = (e: FormEvent) => {
        e.preventDefault();
        version.post(`/documents/${doc.id}/versions`, { forceFormData: true, preserveScroll: true, onSuccess: () => version.reset() });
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
                                    options={options.users.map((u) => ({ value: String(u.id), label: u.name }))}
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
                    <ul className="divide-y divide-border text-sm">
                        {versions.map((v) => (
                            <li key={v.number} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                <span className="font-semibold">v{v.number}</span>
                                {v.current && <Badge tone="green">Current</Badge>}
                                <span className="text-muted-foreground">
                                    {v.filename} · {formatSize(v.size)} · {v.by ?? 'Unknown'} · {formatDateTime(v.at)}
                                </span>
                                {v.note && <span className="w-full text-xs text-muted-foreground">Note: {v.note}</span>}
                                {can.download && (
                                    <a className={`${linkButton} ml-auto`} href={`/documents/${doc.id}/download?version=${v.number}`}>
                                        Download
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>

                    {can.update && !doc.archived && !doc.in_review && (
                        <form onSubmit={submitVersion} className="mt-5 grid gap-3 border-t border-border pt-5 md:grid-cols-[1fr_1fr_auto] md:items-end">
                            <Field label="Upload a new version" htmlFor="ver-file" error={(version.errors as Record<string, string>).file} hint={mimes.join(', ')}>
                                <input id="ver-file" type="file" className={inputClass} required accept={mimes.map((m) => `.${m}`).join(',')} onChange={(e) => version.setData('file', e.target.files?.[0] ?? null)} />
                            </Field>
                            <Field label="What changed" htmlFor="ver-note" error={(version.errors as Record<string, string>).change_note}>
                                <input id="ver-note" className={inputClass} value={version.data.change_note} onChange={(e) => version.setData('change_note', e.target.value)} maxLength={1000} />
                            </Field>
                            <button type="submit" className={primaryButton} disabled={version.processing}>
                                Upload
                            </button>
                        </form>
                    )}
                </Card>
            )}

            <Card title="Linked records" description="Where this document is used. Linking does not give anyone extra access to the document.">
                {links.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Not linked to any project, task, ticket or employee.</p>
                ) : (
                    <ul className="space-y-2 text-sm">
                        {links.map((l) => (
                            <li key={l.id} className="flex items-center gap-2">
                                <Link2 className="size-4 text-muted-foreground" aria-hidden />
                                <span className="text-xs font-semibold text-muted-foreground uppercase">{LINK_LABELS[l.type] ?? l.type}</span>
                                {l.href ? (
                                    <Link href={l.href} className="font-medium hover:text-primary">
                                        {l.label}
                                    </Link>
                                ) : (
                                    <span className="text-muted-foreground">{l.label}</span>
                                )}
                                {can.update && !doc.archived && (
                                    <button type="button" className="ml-auto text-xs font-semibold text-destructive hover:underline" onClick={() => router.delete(`/documents/${doc.id}/links/${l.id}`, { preserveScroll: true })}>
                                        Remove
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {can.update && !doc.archived && (
                    <form
                        className="mt-4 flex flex-wrap items-end gap-3 border-t border-border pt-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            link.post(`/documents/${doc.id}/links`, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    link.setData('linkable_id', '');
                                    setLinkQuery('');
                                },
                            });
                        }}
                    >
                        <Field label="Link to" htmlFor="link-type" error={(link.errors as Record<string, string>).linkable_type}>
                            <select
                                id="link-type"
                                className={inputClass}
                                value={link.data.linkable_type}
                                onChange={(e) => {
                                    link.setData((current) => ({ ...current, linkable_type: e.target.value, linkable_id: '' }));
                                    setLinkQuery('');
                                }}
                            >
                                {linkTypes.map((t) => (
                                    <option key={t} value={t}>
                                        {LINK_LABELS[t] ?? t}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Search" htmlFor="link-search" hint="Type a name or number to narrow the list.">
                            <input
                                id="link-search"
                                className={inputClass}
                                value={linkQuery}
                                onChange={(e) => setLinkQuery(e.target.value)}
                                placeholder="Search…"
                            />
                        </Field>
                        <Field label="Record" htmlFor="link-id" error={(link.errors as Record<string, string>).linkable_id}>
                            <select
                                id="link-id"
                                className={inputClass}
                                value={link.data.linkable_id}
                                onChange={(e) => link.setData('linkable_id', e.target.value)}
                                required
                            >
                                <option value="">{linkOptionsLoading ? 'Loading…' : 'Choose…'}</option>
                                {linkOptions.map((option) => (
                                    <option key={option.id} value={String(option.id)}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <button type="submit" className={primaryButton} disabled={link.processing || link.data.linkable_id === ''}>
                            Link
                        </button>
                    </form>
                )}
            </Card>

            {can.share && (
                <Card title="Sharing" description="Give one person or department access to this document only. It does not open anything else.">
                    {shares.length > 0 && (
                        <ul className="mb-4 divide-y divide-border text-sm">
                            {shares.map((s) => (
                                <li key={s.id} className="flex flex-wrap items-center gap-3 py-2">
                                    <span className="font-medium">{s.grantee}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {s.grantee_type} · {s.permission}
                                        {s.expires_at ? ` · until ${formatDateTime(s.expires_at)}` : ''}
                                    </span>
                                    <button type="button" className="ml-auto text-xs font-semibold text-destructive hover:underline" onClick={() => router.post(`/documents/${doc.id}/shares/${s.id}/revoke`, {}, { preserveScroll: true })}>
                                        Revoke
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form
                        className="grid gap-3 md:grid-cols-5 md:items-end"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!share.data.grantee_id) {
                                share.setError('grantee_id', 'Choose who to share with.');
                                return;
                            }
                            share.post(`/documents/${doc.id}/shares`, { preserveScroll: true, onSuccess: () => share.reset('grantee_id', 'expires_at') });
                        }}
                    >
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
                                searchPlaceholder={share.data.grantee_type === 'user' ? 'Search people…' : 'Search organizations…'}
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
                        <button type="submit" className={primaryButton} disabled={share.processing}>
                            Share
                        </button>
                    </form>
                </Card>
            )}

            <AuditHistory type="business_document" id={doc.id} />
        </AccessShell>
    );
}
