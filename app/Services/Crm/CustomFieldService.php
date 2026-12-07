<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomFieldService
{
    /**
     * @param  array<string, mixed>  $submitted
     */
    public function saveValues(CrmEntityType $entityType, int $entityId, array $submitted): void
    {
        $definitions = $this->activeDefinitions($entityType);

        // Validate before the transaction so a rejection never depends on rolling back writes.
        $this->assertValidSubmission($definitions, $submitted);

        DB::transaction(function () use ($definitions, $submitted, $entityType, $entityId): void {
            foreach ($definitions as $definition) {
                $raw = $submitted[$definition->key] ?? null;

                $isEmpty = $raw === null || $raw === '' || (is_array($raw) && empty($raw));

                $payload = [
                    'value_text' => null,
                    'value_number' => null,
                    'value_date' => null,
                    'value_boolean' => null,
                    'option_id' => null,
                    'value_json' => null,
                ];

                if (! $isEmpty) {
                    $payload = $this->resolvePayload($definition, $raw);
                }

                CustomFieldValue::query()->updateOrCreate(
                    [
                        'definition_id' => $definition->id,
                        'entity_type' => $entityType,
                        'entity_id' => $entityId,
                    ],
                    $payload,
                );
            }
        });
    }

    /**
     * Run the same checks saveValues() runs, without writing anything.
     * Used by dry-run surfaces (e.g. lead import preview) so they cannot promise
     * something the real save would reject.
     *
     * @param  array<string, mixed>  $submitted
     *
     * @throws ValidationException
     */
    public function validateSubmission(CrmEntityType $entityType, array $submitted): void
    {
        $this->assertValidSubmission($this->activeDefinitions($entityType), $submitted);
    }

    /**
     * @param  Collection<int, CustomFieldDefinition>  $definitions
     * @param  array<string, mixed>  $submitted
     *
     * @throws ValidationException
     */
    private function assertValidSubmission($definitions, array $submitted): void
    {
        foreach ($definitions as $definition) {
            $raw = $submitted[$definition->key] ?? null;

            $isEmpty = $raw === null || $raw === '' || (is_array($raw) && empty($raw));

            if ($definition->is_required && $isEmpty) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "The {$definition->name} field is required.",
                ]);
            }

            if (! $isEmpty) {
                $this->validateRules($definition, $raw);
                $this->resolvePayload($definition, $raw);
            }
        }
    }

    /**
     * @return Collection<int, CustomFieldDefinition>
     */
    private function activeDefinitions(CrmEntityType $entityType)
    {
        return CustomFieldDefinition::query()
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->with('options')
            ->get();
    }

    /**
     * Type coercion plus option resolution. Throws for unknown/inactive options, so calling
     * it without writing is a complete validation of a non-empty submission.
     *
     * @return array<string, mixed>
     */
    private function resolvePayload(CustomFieldDefinition $definition, mixed $raw): array
    {
        return match ($definition->field_type) {
            CustomFieldType::Number => [
                'value_text' => null,
                'value_number' => $raw,
                'value_date' => null,
                'value_boolean' => null,
                'option_id' => null,
                'value_json' => null,
            ],
            CustomFieldType::Date => [
                'value_text' => null,
                'value_number' => null,
                'value_date' => $raw,
                'value_boolean' => null,
                'option_id' => null,
                'value_json' => null,
            ],
            CustomFieldType::Boolean => [
                'value_text' => null,
                'value_number' => null,
                'value_date' => null,
                'value_boolean' => (bool) $raw,
                'option_id' => null,
                'value_json' => null,
            ],
            CustomFieldType::Select => $this->selectPayload($definition, (string) $raw),
            CustomFieldType::MultiSelect => $this->multiSelectPayload($definition, $raw),
            default => [
                'value_text' => (string) $raw,
                'value_number' => null,
                'value_date' => null,
                'value_boolean' => null,
                'option_id' => null,
                'value_json' => null,
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function valuesFor(CrmEntityType $entityType, int $entityId): array
    {
        return CustomFieldValue::query()
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->with(['definition', 'option'])
            ->get()
            ->mapWithKeys(function (CustomFieldValue $value) {
                $type = $value->definition?->field_type;

                $resolved = match ($type) {
                    CustomFieldType::Number => $value->value_number,
                    CustomFieldType::Date => $value->value_date?->toDateString(),
                    CustomFieldType::Boolean => $value->value_boolean,
                    CustomFieldType::MultiSelect => $value->value_json ?? [],
                    CustomFieldType::Select => $value->value_text ?? ($value->option?->value ?? $value->option_id),
                    default => $value->value_text,
                };

                return [$value->definition?->key ?? (string) $value->definition_id => $resolved];
            })
            ->all();
    }

    /**
     * Filter entities by value_text LIKE %$term% across definitions where is_searchable = true.
     */
    public static function applySearch(Builder $query, string|CrmEntityType $entityType, string $term): Builder
    {
        $type = $entityType instanceof CrmEntityType ? $entityType->value : $entityType;

        return $query->whereIn($query->getModel()->getQualifiedKeyName(), function ($sub) use ($type, $term) {
            $sub->select('custom_field_values.entity_id')
                ->from('custom_field_values')
                ->join('custom_field_definitions', 'custom_field_definitions.id', '=', 'custom_field_values.definition_id')
                ->where('custom_field_values.entity_type', $type)
                ->where('custom_field_definitions.is_searchable', true)
                ->where('custom_field_values.value_text', 'LIKE', '%'.$term.'%');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function selectPayload(CustomFieldDefinition $definition, string $raw): array
    {
        $option = $definition->options->first(function ($opt) use ($raw) {
            return (string) $opt->value === (string) $raw || (string) $opt->id === (string) $raw;
        });

        if (! $option) {
            throw ValidationException::withMessages([
                "custom_fields.{$definition->key}" => "The selected {$definition->name} is invalid.",
            ]);
        }

        if (! $option->is_active) {
            throw ValidationException::withMessages([
                "custom_fields.{$definition->key}" => "The selected option for {$definition->name} is inactive.",
            ]);
        }

        return [
            'value_text' => $option->value,
            'value_number' => null,
            'value_date' => null,
            'value_boolean' => null,
            'option_id' => null,
            'value_json' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function multiSelectPayload(CustomFieldDefinition $definition, mixed $raw): array
    {
        if (! is_array($raw)) {
            throw ValidationException::withMessages([
                "custom_fields.{$definition->key}" => "The {$definition->name} field must be an array of option IDs.",
            ]);
        }

        $activeOptions = $definition->options->where('is_active', true)->keyBy('id');
        $allOptions = $definition->options->keyBy('id');

        $selectedIds = [];
        foreach ($raw as $item) {
            $id = is_numeric($item) ? (int) $item : null;
            if ($id === null || ! $allOptions->has($id)) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "One or more selected options for {$definition->name} are invalid.",
                ]);
            }

            if (! $activeOptions->has($id)) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "One or more selected options for {$definition->name} are inactive.",
                ]);
            }

            $selectedIds[] = $id;
        }

        return [
            'value_text' => null,
            'value_number' => null,
            'value_date' => null,
            'value_boolean' => null,
            'option_id' => null,
            'value_json' => array_values(array_unique($selectedIds)),
        ];
    }

    private function validateRules(CustomFieldDefinition $definition, mixed $raw): void
    {
        $rules = $definition->validation_rules;
        if (! is_array($rules) || empty($rules)) {
            return;
        }

        if (in_array($definition->field_type, [CustomFieldType::Text, CustomFieldType::Textarea], true)) {
            $str = (string) $raw;
            $len = mb_strlen($str);

            if (isset($rules['min_length']) && $len < (int) $rules['min_length']) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "The {$definition->name} must be at least {$rules['min_length']} characters.",
                ]);
            }

            if (isset($rules['max_length']) && $len > (int) $rules['max_length']) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "The {$definition->name} may not be greater than {$rules['max_length']} characters.",
                ]);
            }

            if (! empty($rules['regex'])) {
                $pattern = $rules['regex'];
                if (! preg_match('/^([\/#~%]).*\1[imsxADSUXJu]*$/', $pattern)) {
                    $pattern = '/'.str_replace('/', '\/', $pattern).'/';
                }
                if (! @preg_match($pattern, $str)) {
                    throw ValidationException::withMessages([
                        "custom_fields.{$definition->key}" => "The {$definition->name} format is invalid.",
                    ]);
                }
            }
        } elseif ($definition->field_type === CustomFieldType::Number) {
            $num = (float) $raw;

            if (isset($rules['min']) && $num < (float) $rules['min']) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "The {$definition->name} must be at least {$rules['min']}.",
                ]);
            }

            if (isset($rules['max']) && $num > (float) $rules['max']) {
                throw ValidationException::withMessages([
                    "custom_fields.{$definition->key}" => "The {$definition->name} may not be greater than {$rules['max']}.",
                ]);
            }
        }
    }
}
