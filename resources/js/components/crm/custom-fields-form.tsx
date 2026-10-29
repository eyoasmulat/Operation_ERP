import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import type { FieldDefinition } from '../../types/crm';

type Props = {
    entityType: string;
    definitions?: FieldDefinition[];
    values: Record<string, string | number | boolean | null>;
    errors: Record<string, string>;
    onChange: (key: string, value: string | boolean) => void;
};

export default function CustomFieldsForm({ entityType, definitions = [], values, errors, onChange }: Props) {
    const fields = definitions.filter((definition) => definition.entity_type === entityType);

    if (fields.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-4 md:grid-cols-2">
            {fields.map((definition) => {
                const error = errors[`custom_fields.${definition.key}`];
                const current = values[definition.key];

                return (
                    <FormField
                        key={definition.key}
                        label={definition.name}
                        htmlFor={`cf-${definition.key}`}
                        required={definition.is_required}
                        error={error}
                    >
                        {definition.field_type === 'textarea' ? (
                            <Textarea
                                id={`cf-${definition.key}`}
                                value={String(current ?? '')}
                                hasError={Boolean(error)}
                                onChange={(event) => onChange(definition.key, event.target.value)}
                            />
                        ) : definition.field_type === 'select' ? (
                            <Select
                                id={`cf-${definition.key}`}
                                value={String(current ?? '')}
                                hasError={Boolean(error)}
                                onChange={(event) => onChange(definition.key, event.target.value)}
                            >
                                <option value="">Select…</option>
                                {(definition.options ?? []).map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </Select>
                        ) : definition.field_type === 'boolean' ? (
                            <label className="flex items-center gap-2 text-sm text-foreground">
                                <input
                                    id={`cf-${definition.key}`}
                                    type="checkbox"
                                    checked={Boolean(current)}
                                    onChange={(event) => onChange(definition.key, event.target.checked)}
                                />
                                Yes
                            </label>
                        ) : (
                            <Input
                                id={`cf-${definition.key}`}
                                type={definition.field_type === 'number' ? 'number' : definition.field_type === 'date' ? 'date' : 'text'}
                                value={String(current ?? '')}
                                hasError={Boolean(error)}
                                onChange={(event) => onChange(definition.key, event.target.value)}
                            />
                        )}
                    </FormField>
                );
            })}
        </div>
    );
}
