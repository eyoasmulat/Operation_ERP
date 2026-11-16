import { inputClass } from '../access/ui';
import type { TicketFieldDefinitionOption } from './ticket-types';

type Props = {
    definitions: TicketFieldDefinitionOption[];
    values: Record<string, string>;
    onChange: (definitionId: number, value: string) => void;
    errors?: Record<string, string>;
};

export default function TicketDynamicFields({
    definitions,
    values,
    onChange,
    errors = {},
}: Props) {
    const visibleFields = definitions;

    if (visibleFields.length === 0) {
        return null;
    }

    return (
        <div className="rounded-xl border border-border bg-muted/20 p-4 space-y-3">
            <div className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                Additional Details
            </div>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                {visibleFields.map((field) => {
                    const key = String(field.id);
                    const value = values[key] ?? '';
                    const error = errors[`field_values.${key}`];

                    return (
                        <div
                            key={field.id}
                            className={field.field_type === 'textarea' ? 'sm:col-span-2' : ''}
                        >
                            <label className="mb-1 block text-xs font-semibold text-foreground">
                                {field.name}
                                {field.is_required && <span className="ml-1 text-red-500">*</span>}
                            </label>

                            {field.field_type === 'textarea' ? (
                                <textarea
                                    rows={2}
                                    value={value}
                                    placeholder={field.placeholder ?? ''}
                                    onChange={(e) => onChange(field.id, e.target.value)}
                                    className={inputClass}
                                />
                            ) : field.field_type === 'select' ? (
                                <select
                                    value={value}
                                    onChange={(e) => onChange(field.id, e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">{field.placeholder ?? 'Select...'}</option>
                                    {(field.options ?? []).map((opt) => (
                                        <option key={opt} value={opt}>
                                            {opt}
                                        </option>
                                    ))}
                                </select>
                            ) : field.field_type === 'boolean' ? (
                                <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                    <input
                                        type="checkbox"
                                        checked={value === '1' || value === 'true'}
                                        onChange={(e) => onChange(field.id, e.target.checked ? '1' : '0')}
                                        className="rounded border-input"
                                    />
                                    <span>{field.placeholder || 'Yes'}</span>
                                </label>
                            ) : (
                                <input
                                    type={
                                        field.field_type === 'number'
                                            ? 'number'
                                            : field.field_type === 'date'
                                              ? 'date'
                                              : field.field_type === 'email'
                                                ? 'email'
                                                : field.field_type === 'phone'
                                                  ? 'tel'
                                                  : 'text'
                                    }
                                    value={value}
                                    placeholder={field.placeholder ?? ''}
                                    onChange={(e) => onChange(field.id, e.target.value)}
                                    className={inputClass}
                                />
                            )}

                            {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
