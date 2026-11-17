import FormField from '../ui/form-field';
import Input from '../ui/input';
import Textarea from '../ui/textarea';
import { SearchableSelect } from '../common/searchable-select';
import type { FieldDefinition } from '../../types/crm';

type Props = {
    entityType: string;
    definitions?: FieldDefinition[];
    values: Record<string, any>;
    errors: Record<string, string>;
    onChange: (key: string, value: any) => void;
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
                            <SearchableSelect
                                id={`cf-${definition.key}`}
                                options={(definition.options ?? []).map((option) => ({
                                    value: option.value,
                                    label: option.label,
                                }))}
                                value={String(current ?? '')}
                                onChange={(val) => onChange(definition.key, val)}
                                placeholder="Select…"
                                searchPlaceholder={`Search ${definition.name.toLowerCase()}…`}
                                clearable={!definition.is_required}
                                hasError={Boolean(error)}
                            />
                        ) : definition.field_type === 'multi_select' ? (
                            <div className="flex flex-wrap gap-2 pt-1">
                                {(definition.options ?? []).map((option) => {
                                    const selectedList = Array.isArray(current)
                                        ? current
                                        : (typeof current === 'string' && current ? [current] : []);
                                    const isSelected = selectedList.includes(option.value) || selectedList.includes(option.id);

                                    return (
                                        <label
                                            key={option.id ?? option.value}
                                            className={`inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold transition-colors ${
                                                isSelected
                                                    ? 'border-primary bg-primary/10 text-primary'
                                                    : 'border-border bg-card text-muted-foreground hover:bg-muted'
                                            }`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="sr-only"
                                                checked={isSelected}
                                                onChange={(e) => {
                                                    const next = e.target.checked
                                                        ? [...selectedList, option.value]
                                                        : selectedList.filter((v: any) => v !== option.value && v !== option.id);
                                                    onChange(definition.key, next);
                                                }}
                                            />
                                            <span>{option.label}</span>
                                        </label>
                                    );
                                })}
                            </div>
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
