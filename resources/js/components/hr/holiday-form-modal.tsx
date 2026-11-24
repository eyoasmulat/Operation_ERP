
import { FormEvent, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../components/shadcn/dialog';
import { Input } from '../../components/shadcn/input';
import FormField from '@/components/ui/form-field';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
};

/** Add a company holiday (Figma: "Add a holiday"). */
export default function HolidayFormModal({ open, onOpenChange, onSaved }: Props) {
    const form = useForm({ date: '', name: '' });
    const { setData, clearErrors } = form;

    useEffect(() => {
        if (open) {
            clearErrors();
            setData({ date: '', name: '' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post('/leave/holidays', {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onSaved();
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="gap-0 p-0 sm:max-w-[480px]">
                <DialogHeader className="px-7 pt-6 pb-4">
                    <DialogTitle>Add a holiday</DialogTitle>
                    <DialogDescription>
                        Working-day leave skips these dates, in addition to weekends.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate>
                    <div className="space-y-4 px-7 pb-6">
                        <FormField
                            label="Date"
                            htmlFor="holiday_date"
                            error={form.errors.date}
                            required
                        >
                            <Input
                                id="holiday_date"
                                type="date"
                                required
                                value={form.data.date}
                                onChange={(event) => form.setData('date', event.target.value)}
                                aria-invalid={Boolean(form.errors.date)}
                            />
                        </FormField>

                        <FormField
                            label="Name"
                            htmlFor="holiday_name"
                            error={form.errors.name}
                            required
                        >
                            <Input
                                id="holiday_name"
                                required
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                aria-invalid={Boolean(form.errors.name)}
                            />
                        </FormField>
                    </div>

                    <DialogFooter className="border-t border-border px-7 py-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>

                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving...' : 'Add holiday'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
