import { FormEvent } from 'react';
import { Link } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { useInertiaProps } from '@/hooks/use-inertia-props';
import UnitFields, { type UnitFormProps, useUnitForm } from './unit-fields';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'create' | 'edit';
    unitId?: number | null;
    onSaved?: () => void;
};

export default function UnitFormModal({ open, onOpenChange, mode, unitId, onSaved }: Props) {
    const url = mode === 'create' ? '/organization/units/create' : `/organization/units/${unitId}/edit`;
    const { props, failed } = useInertiaProps<UnitFormProps>(url, open);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-2xl">
                <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                    <DialogTitle>{mode === 'create' ? 'Add unit' : 'Edit unit'}</DialogTitle>
                    <DialogDescription>
                        {mode === 'create'
                            ? 'Create the unit first; you can add people and roles from its page.'
                            : props?.unit
                              ? `Update details for ${props.unit.name}.`
                              : 'Update this unit.'}
                    </DialogDescription>
                </DialogHeader>

                {props ? (
                    <UnitModalBody
                        key={`${mode}-${unitId ?? 'new'}`}
                        props={props}
                        mode={mode}
                        onCancel={() => onOpenChange(false)}
                        onSaved={() => {
                            onOpenChange(false);
                            onSaved?.();
                        }}
                    />
                ) : failed ? (
                    <div className="space-y-3 px-7 py-10 text-sm">
                        <p className="text-muted-foreground">The form could not be loaded. Refresh the page and try again, or open the full page.</p>
                        <Link href={url} className="font-semibold text-primary hover:underline">
                            Open the full page
                        </Link>
                    </div>
                ) : (
                    <div className="flex items-center justify-center gap-2 px-7 py-16 text-sm text-muted-foreground" role="status">
                        <Loader2 className="size-4 animate-spin" /> Loading form...
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

function UnitModalBody({ props, mode, onCancel, onSaved }: { props: UnitFormProps; mode: 'create' | 'edit'; onCancel: () => void; onSaved: () => void }) {
    const { unit, default_parent_id, parents, types, lead_options, is_unit_lead, can } = props;
    const form = useUnitForm(unit, default_parent_id);
    const isCreate = mode === 'create' || unit === null;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isCreate) {
            form.post('/organization/units');
        } else if (unit) {
            form.put(`/organization/units/${unit.id}`, { preserveScroll: true, onSuccess: onSaved });
        }
    }

    return (
        <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
            <div className="flex-1 overflow-y-auto px-7 py-6">
                <UnitFields
                    form={form}
                    parents={parents}
                    types={types}
                    lead_options={lead_options}
                    disabled={!can.update}
                    idPrefix="modal_unit"
                    unitId={unit?.id}
                    isUnitLead={is_unit_lead}
                />
            </div>

            <DialogFooter className="border-t border-border px-7 py-4">
                <Button type="button" variant="outline" onClick={onCancel}>
                    {can.update ? 'Cancel' : 'Close'}
                </Button>
                {can.update && (
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Saving...' : isCreate ? 'Create unit' : 'Save changes'}
                    </Button>
                )}
            </DialogFooter>
        </form>
    );
}
