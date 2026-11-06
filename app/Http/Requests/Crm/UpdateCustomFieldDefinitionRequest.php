<?php

namespace App\Http\Requests\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomFieldDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crm_settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var CustomFieldDefinition|null $definition */
        $definition = $this->route('custom_field') ?? $this->route('customField');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'is_searchable' => ['sometimes', 'boolean'],
            'validation_rules' => ['nullable', 'array'],
            'field_type' => [
                'sometimes',
                Rule::enum(CustomFieldType::class),
                function (string $attribute, mixed $value, Closure $fail) use ($definition): void {
                    if ($definition && $definition->values()->exists()) {
                        $currentType = $definition->field_type instanceof CustomFieldType ? $definition->field_type->value : (string) $definition->field_type;
                        $newType = $value instanceof CustomFieldType ? $value->value : (string) $value;
                        if ($currentType !== $newType) {
                            $fail('Cannot change field type because records already have stored values for this field.');
                        }
                    }
                },
            ],
            'entity_type' => [
                'sometimes',
                Rule::enum(CrmEntityType::class),
                function (string $attribute, mixed $value, Closure $fail) use ($definition): void {
                    if ($definition && $definition->values()->exists()) {
                        $currentEntity = $definition->entity_type instanceof CrmEntityType ? $definition->entity_type->value : (string) $definition->entity_type;
                        $newEntity = $value instanceof CrmEntityType ? $value->value : (string) $value;
                        if ($currentEntity !== $newEntity) {
                            $fail('Cannot change entity type because records already have stored values for this field.');
                        }
                    }
                },
            ],
            'options' => ['sometimes', 'array'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.label' => ['required_with:options', 'string', 'max:100'],
            'options.*.value' => ['required_with:options', 'string', 'max:100'],
            'options.*.is_active' => ['sometimes', 'boolean'],
            'options.*.sort_order' => ['sometimes', 'integer'],
        ];
    }
}
