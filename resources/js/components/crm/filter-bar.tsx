import { FormEvent } from 'react';
import { router } from '@inertiajs/react';
import Button from '../ui/button';
import Input from '../ui/input';
import Select from '../ui/select';
import type { Option } from '../../types';

type Field = {
    name: string;
    type: 'search' | 'select';
    placeholder?: string;
    options?: Option[];
    emptyLabel?: string;
};

type Props = {
    action: string;
    values: Record<string, string | undefined>;
    fields: Field[];
};

export default function FilterBar({ action, values, fields }: Props) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const payload: Record<string, string> = {};

        fields.forEach((field) => {
            payload[field.name] = String(form.get(field.name) ?? '');
        });

        router.get(action, payload, { preserveState: true });
    }

    return (
        <form onSubmit={submit} className="mb-4 flex flex-wrap gap-3" method="get">
            {fields.map((field) =>
                field.type === 'select' ? (
                    <Select key={field.name} name={field.name} defaultValue={values[field.name] ?? ''} className="w-44">
                        <option value="">{field.emptyLabel ?? 'All'}</option>
                        {(field.options ?? []).map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                ) : (
                    <Input
                        key={field.name}
                        name={field.name}
                        defaultValue={values[field.name] ?? ''}
                        placeholder={field.placeholder}
                        className="max-w-xs"
                    />
                ),
            )}
            <Button type="submit" variant="secondary">
                Filter
            </Button>
        </form>
    );
}
