import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { StatusOption } from '../../types/crm';
import Button from '../ui/button';
import InputError from '../ui/input-error';
import Select from '../ui/select';

type Props = { url: string; options: StatusOption[] };

export default function StatusChanger({ url, options }: Props) {
    const [value, setValue] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    if (options.length === 0) {
        return <p className="text-sm text-muted-foreground">No further status changes are possible.</p>;
    }

    function submit() {
        if (!value) {
            setError('Choose a status first.');
            return;
        }

        router.patch(
            url,
            { status: value },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: (errors) => setError(errors.status ?? 'The status could not be changed.'),
                onSuccess: () => {
                    setValue('');
                    setError('');
                },
            },
        );
    }

    return (
        <div>
            <div className="flex items-center gap-2">
                <Select
                    aria-label="New status"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    hasError={error !== ''}
                    className="max-w-xs"
                >
                    <option value="">Change status to…</option>
                    {options.map((option) => {
                        const value = option.value ?? option.key ?? '';

                        return (
                            <option key={value} value={value}>
                                {option.label}
                            </option>
                        );
                    })}
                </Select>
                <Button variant="secondary" loading={busy} onClick={submit}>
                    Update status
                </Button>
            </div>
            <InputError message={error} />
        </div>
    );
}
