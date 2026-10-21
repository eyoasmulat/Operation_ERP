<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomFieldService
{
    /**
     * @param  array<string, mixed>  $submitted
     */
    public function saveValues(CrmEntityType $entityType, int $entityId, array $submitted): void
    {
        $definitions = CustomFieldDefinition::query()
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->with('options')
            ->get();

        DB::transaction(function () use ($definitions, $submitted, $entityType, $entityId) {
            foreach ($definitions as $definition) {
                $raw = $submitted[$definition->key] ?? null;

                if ($definition->is_required && ($raw === null || $raw === '')) {
                    throw ValidationException::withMessages([
                        "custom_fields.{$definition->key}" => "The {$definition->name} field is required.",
                    ]);
                }

                $payload = [
                    'value_text' => null,
                    'value_number' => null,
                    'value_date' => null,
                    'value_boolean' => null,
                ];

                if ($raw !== null && $raw !== '') {
                    $payload = match ($definition->field_type) {
                        CustomFieldType::Number => ['value_number' => $raw, 'value_text' => null, 'value_date' => null, 'value_boolean' => null],
                        CustomFieldType::Date => ['value_date' => $raw, 'value_text' => null, 'value_number' => null, 'value_boolean' => null],
                        CustomFieldType::Boolean => ['value_boolean' => (bool) $raw, 'value_text' => null, 'value_number' => null, 'value_date' => null],
                        CustomFieldType::Select => $this->selectPayload($definition, (string) $raw),
                        default => ['value_text' => (string) $raw, 'value_number' => null, 'value_date' => null, 'value_boolean' => null],
                    };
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
     * @return array<string, mixed>
     */
    public function valuesFor(CrmEntityType $entityType, int $entityId): array
    {
        return CustomFieldValue::query()
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->with('definition')
            ->get()
            ->mapWithKeys(function (CustomFieldValue $value) {
                $type = $value->definition?->field_type;

                $resolved = match ($type) {
                    CustomFieldType::Number => $value->value_number,
                    CustomFieldType::Date => $value->value_date?->toDateString(),
                    CustomFieldType::Boolean => $value->value_boolean,
                    default => $value->value_text,
                };

                return [$value->definition?->key ?? (string) $value->definition_id => $resolved];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function selectPayload(CustomFieldDefinition $definition, string $raw): array
    {
        $allowed = $definition->options->pluck('value')->all();

        if (! in_array($raw, $allowed, true)) {
            throw ValidationException::withMessages([
                "custom_fields.{$definition->key}" => "The selected {$definition->name} is invalid.",
            ]);
        }

        return [
            'value_text' => $raw,
            'value_number' => null,
            'value_date' => null,
            'value_boolean' => null,
        ];
    }
}
