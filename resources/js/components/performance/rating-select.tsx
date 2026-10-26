import { inputClass } from '@/components/access/ui';

type Props = {
    id: string;
    value: string;
    labels: Record<string, string>;
    onChange: (value: string) => void;
    disabled?: boolean;
};

/** A person picks the rating. Nothing in the interface pre-selects or suggests one. */
export default function RatingSelect({ id, value, labels, onChange, disabled }: Props) {
    return (
        <select id={id} value={value} disabled={disabled} onChange={(event) => onChange(event.target.value)} className={inputClass}>
            <option value="">Not rated</option>
            {Object.entries(labels).map(([score, label]) => (
                <option key={score} value={score}>
                    {score} · {label}
                </option>
            ))}
        </select>
    );
}
