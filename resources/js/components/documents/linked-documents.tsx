import { Link, router } from '@inertiajs/react';
import { FileText, Link2, Plus } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Card } from '@/components/access/ui';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Button } from '@/components/shadcn/button';

type Row = {
    id: number;
    number: string;
    title: string;
    status: string;
    version: number;
    expires_on: string | null;
    owner: string | null;
    href: string;
    download: string | null;
};

type DocOption = { id: number; label: string };

/**
 * Dynamic "Controlled documents" panel for any ERP record registered in config/documents.php.
 * Loads visible linked documents from the server, lets authorized users upload a new document
 * pre-linked to this record, or attach an existing controlled document inline.
 */
export default function LinkedDocuments({ type, id }: { type: string; id: number }) {
    const [rows, setRows] = useState<Row[] | null>(null);
    const [canUpload, setCanUpload] = useState(false);
    const [canLink, setCanLink] = useState(false);
    const [newHref, setNewHref] = useState('/documents/create');
    const [hidden, setHidden] = useState(false);

    const [pickerOpen, setPickerOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [docOptions, setDocOptions] = useState<DocOption[]>([]);
    const [loadingOptions, setLoadingOptions] = useState(false);
    const [selectedDocId, setSelectedDocId] = useState('');
    const [linking, setLinking] = useState(false);

    const loadLinked = useCallback(() => {
        let alive = true;

        fetch(`/documents/linked/${type}/${id}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then((json: { documents: Row[]; can: { upload: boolean; link?: boolean; new_href: string } }) => {
                if (!alive) {
                    return;
                }

                setRows(json.documents);
                setCanUpload(json.can.upload);
                setCanLink(Boolean(json.can.link));
                setNewHref(json.can.new_href);
            })
            .catch(() => alive && setHidden(true));

        return () => {
            alive = false;
        };
    }, [type, id]);

    useEffect(() => loadLinked(), [loadLinked]);

    useEffect(() => {
        if (!pickerOpen || !canLink) {
            return;
        }

        let cancelled = false;
        setLoadingOptions(true);

        const timer = window.setTimeout(() => {
            const qs = new URLSearchParams({ q: searchQuery.trim() }).toString();
            fetch(`/documents/quick-search?${qs}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(async (res) => {
                    const json = (await res.json().catch(() => ({}))) as { data?: DocOption[] };
                    if (!cancelled) {
                        setDocOptions(res.ok && Array.isArray(json.data) ? json.data : []);
                    }
                })
                .finally(() => {
                    if (!cancelled) {
                        setLoadingOptions(false);
                    }
                });
        }, 200);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [pickerOpen, canLink, searchQuery]);

    function handleAttachExisting() {
        if (!selectedDocId) {
            return;
        }
        setLinking(true);
        router.post(
            `/documents/${selectedDocId}/links`,
            { linkable_type: type, linkable_id: id },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedDocId('');
                    setPickerOpen(false);
                    loadLinked();
                },
                onFinish: () => setLinking(false),
            },
        );
    }

    if (hidden || rows === null) {
        return null;
    }

    if (rows.length === 0 && !canUpload && !canLink) {
        return null;
    }

    const existingIds = new Set(rows.map((r) => String(r.id)));
    const availableOptions = docOptions
        .filter((o) => !existingIds.has(String(o.id)))
        .map((o) => ({ value: String(o.id), label: o.label }));

    return (
        <Card title="Controlled documents" description="Numbered, versioned documents (contracts, proformas, licenses, delivery notes) linked to this record.">
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">No controlled documents linked yet.</p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {rows.map((d) => (
                        <li key={d.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                            <FileText className="size-4 text-muted-foreground" aria-hidden />
                            <Link href={d.href} className="font-medium hover:text-primary">
                                {d.title}
                            </Link>
                            <span className="font-mono text-xs text-muted-foreground">
                                {d.number} · v{d.version}
                            </span>
                            <span className="text-xs text-muted-foreground">{d.status}</span>
                            {d.expires_on && <span className="text-xs text-amber-700">expires {d.expires_on}</span>}
                            {d.download && (
                                <a href={d.download} className="ml-auto text-xs font-semibold text-primary hover:underline">
                                    Download
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {pickerOpen && canLink && (
                <div className="mt-4 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/20 p-3">
                    <div className="min-w-[240px] flex-1">
                        <SearchableSelect
                            options={availableOptions}
                            value={selectedDocId}
                            onChange={setSelectedDocId}
                            onSearchChange={setSearchQuery}
                            loading={loadingOptions}
                            placeholder="Search controlled documents by number or title..."
                            searchPlaceholder="Type document number or title..."
                            emptyText="No matching documents"
                            clearable
                        />
                    </div>
                    <Button type="button" size="sm" disabled={!selectedDocId || linking} onClick={handleAttachExisting}>
                        <Link2 className="size-3.5" /> {linking ? 'Linking…' : 'Attach'}
                    </Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setPickerOpen(false)}>
                        Cancel
                    </Button>
                </div>
            )}

            {(canUpload || canLink) && (
                <div className="mt-4 flex flex-wrap items-center gap-4">
                    {canUpload && (
                        <Link href={newHref} className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                            <Plus className="size-4" aria-hidden /> Upload new document
                        </Link>
                    )}
                    {canLink && !pickerOpen && (
                        <button
                            type="button"
                            onClick={() => setPickerOpen(true)}
                            className="inline-flex items-center gap-1 text-sm font-semibold text-muted-foreground hover:text-primary"
                        >
                            <Link2 className="size-4" aria-hidden /> Link existing document
                        </button>
                    )}
                </div>
            )}
        </Card>
    );
}
