import Select from '../ui/select';
import type { CrmOptionPair, Option } from '../../types';

type Item =
    | { id?: number | string; name?: string; label?: string; value?: string | number }
    | Option
    | CrmOptionPair;

export default function LookupSelect({
    id,
    value,
    onChange,
    items,
    emptyLabel = 'Select…',
    hasError,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    items: Item[];
    emptyLabel?: string;
    hasError?: boolean;
}) {
    return (
        <Select id={id} value={value} hasError={hasError} onChange={(event) => onChange(event.target.value)}>
            <option value="">{emptyLabel}</option>
            {items.map((item) => {
                const optionValue = 'value' in item ? item.value : String(item.id);
                const label = 'label' in item && item.label ? item.label : 'name' in item ? (item.name ?? optionValue) : optionValue;

                return (
                    <option key={optionValue} value={optionValue}>
                        {label}
                    </option>
                );
            })}
        </Select>
    );
}
