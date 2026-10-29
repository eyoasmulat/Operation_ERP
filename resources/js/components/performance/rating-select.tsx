import { cn } from '@/lib/utils';

type Props = {
    id: string;
    value: string;
    labels: Record<string, string>;
    onChange: (value: string) => void;
    disabled?: boolean;
};

/** The 1–5 scale as five square buttons. A person picks the rating; nothing pre-selects or suggests one. Click the chosen number again to clear it. */
export default function RatingSelect({ id, value, labels, onChange, disabled }: Props) {
    const scores = Object.keys(labels);

    return (
        <div id={id} role="radiogroup" aria-label="Rating" className="flex flex-wrap items-center gap-2">
            {scores.map((score) => {
                const selected = value === score;

                return (
                    <button
                        key={score}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        aria-label={`${score} · ${labels[score]}`}
                        title={`${score} · ${labels[score]}`}
                        disabled={disabled}
                        onClick={() => onChange(selected ? '' : score)}
                        className={cn(
                            'grid size-9 place-items-center rounded-lg border text-sm font-semibold transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60',
                            selected ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card text-foreground hover:bg-secondary',
                        )}
                    >
                        {score}
                    </button>
                );
            })}
            {value !== '' && labels[value] && <span className="ml-1 text-xs text-muted-foreground">{labels[value]}</span>}
        </div>
    );
}
