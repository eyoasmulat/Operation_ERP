import { router } from '@inertiajs/react';
import { useState } from 'react';
import Button from '../ui/button';
import ConfirmDialog from '../common/confirm-dialog';

export default function ArchiveButton({ href, label = 'Archive' }: { href: string; label?: string }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button variant="secondary" onClick={() => setOpen(true)}>
                {label}
            </Button>
            <ConfirmDialog
                open={open}
                title={label}
                description="This archives the record. Related history is kept."
                confirmLabel={label}
                onClose={() => setOpen(false)}
                onConfirm={() => {
                    setOpen(false);
                    router.delete(href);
                }}
            />
        </>
    );
}
