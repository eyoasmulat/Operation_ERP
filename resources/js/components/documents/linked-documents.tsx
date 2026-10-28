import { Link } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Card } from '@/components/access/ui';

type Row = { id: number; number: string; title: string; status: string; version: number; expires_on: string | null; owner: string | null; href: string; download: string | null };

/**
 * "Documents" section for a project, task, ticket or employee page: the controlled documents linked to it that
 * the viewer may open. Loaded from the server, which applies the document access rules, so it never lists a
 * document the person could not open from the Documents page.
 */
export default function LinkedDocuments({ type, id }: { type: 'project' | 'task' | 'ticket' | 'employee'; id: number }) {
    const [rows, setRows] = useState<Row[] | null>(null);
    const [canUpload, setCanUpload] = useState(false);
    const [newHref, setNewHref] = useState('/documents/create');
    const [hidden, setHidden] = useState(false);

    useEffect(() => {
        let alive = true;

        fetch(`/documents/linked/${type}/${id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then((json: { documents: Row[]; can: { upload: boolean; new_href: string } }) => {
                if (!alive) {
                    return;
                }

                setRows(json.documents);
                setCanUpload(json.can.upload);
                setNewHref(json.can.new_href);
            })
            // No documents permission: the section simply does not appear.
            .catch(() => alive && setHidden(true));

        return () => {
            alive = false;
        };
    }, [type, id]);

    if (hidden || rows === null) {
        return null;
    }

    if (rows.length === 0 && !canUpload) {
        return null;
    }

    return (
        <Card title="Controlled documents" description="Numbered, versioned documents linked to this record.">
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">No documents linked yet.</p>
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
                            {d.expires_on && <span className="text-xs text-muted-foreground">expires {d.expires_on}</span>}
                            {d.download && (
                                <a href={d.download} className="ml-auto text-xs font-semibold text-primary hover:underline">
                                    Download
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {canUpload && (
                <Link href={newHref} className="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                    <Plus className="size-4" aria-hidden /> Add a document
                </Link>
            )}
        </Card>
    );
}
