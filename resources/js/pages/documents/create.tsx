import { Link, useForm, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '@/components/access/ui';
import DocumentFields, { type DocumentFormData } from '@/components/documents/document-fields';
import type { FormOptions } from '@/types/documents';
import { LINK_LABELS } from '@/types/documents';

type PageProps = FormOptions & {
    defaults: { organizational_unit_id: number | null; document_date: string };
    link: { type: string; id: number; label: string } | null;
    numberPreview: string;
};

export default function DocumentCreate() {
    const props = usePage<PageProps>().props;
    const [preview, setPreview] = useState(props.numberPreview);

    const form = useForm<DocumentFormData & { file: File | null; links: { type: string; id: number }[] }>({
        title: '',
        description: '',
        document_type: '',
        category: '',
        tags: '',
        document_date: props.defaults.document_date,
        confidentiality: 'internal',
        owner_id: '',
        organizational_unit_id: props.defaults.organizational_unit_id === null ? '' : String(props.defaults.organizational_unit_id),
        reviewer_user_id: '',
        expires_on: '',
        review_due_on: '',
        file: null,
        links: props.link ? [{ type: props.link.type, id: props.link.id }] : [],
    });

    // The number shown here is a preview; the real one is issued when the document is saved.
    useEffect(() => {
        if (form.data.document_type === '') {
            return;
        }

        fetch(`/documents/number-preview?type=${encodeURIComponent(form.data.document_type)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((json: { number: string } | null) => json && setPreview(json.number))
            .catch(() => undefined);
    }, [form.data.document_type]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/documents', { forceFormData: true });
    };

    const errors = form.errors as Record<string, string>;

    return (
        <AccessShell title="New document" description="Upload the file and describe it. The document number is issued when you save.">
            <form onSubmit={submit} className="space-y-6">
                <Card title="Number and file">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div>
                            <div className="mb-1.5 text-sm font-semibold">Document number (preview)</div>
                            <div className="flex h-11 items-center rounded-lg border border-dashed border-input px-3.5 font-mono text-sm">{preview}</div>
                            <p className="mt-1.5 text-xs text-muted-foreground">Built from the company code, document type and date. Change the pattern under Settings.</p>
                        </div>

                        <Field label="File" htmlFor="doc-file" error={errors.file} hint={`${props.mimes.join(', ')} up to ${Math.round(props.maxKb / 1024)} MB. Stored privately.`}>
                            <input id="doc-file" type="file" className={inputClass} required accept={props.mimes.map((m) => `.${m}`).join(',')} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                        </Field>
                    </div>
                </Card>

                <Card title="Details">
                    <DocumentFields data={form.data} setData={form.setData} errors={errors} options={props} idPrefix="new" />
                </Card>

                {form.data.links.length > 0 && props.link && (
                    <Card title="Linked to">
                        <div className="flex items-center gap-2 text-sm">
                            <span className="rounded-full bg-muted px-2.5 py-1 font-medium">
                                {LINK_LABELS[props.link.type] ?? props.link.type}: {props.link.label}
                            </span>
                            <button type="button" className="text-muted-foreground hover:text-foreground" aria-label="Remove link" onClick={() => form.setData('links', [])}>
                                <X className="size-4" />
                            </button>
                        </div>
                    </Card>
                )}

                <div className="flex items-center gap-3">
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Create document'}
                    </button>
                    <Link href="/documents" className="text-sm font-semibold text-muted-foreground hover:text-foreground">
                        Cancel
                    </Link>
                </div>
            </form>
        </AccessShell>
    );
}
