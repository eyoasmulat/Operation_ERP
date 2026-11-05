<?php

namespace App\Http\Requests\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomFieldDefinitionRequest extends FormRequest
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
        return [
            'entity_type' => ['required', Rule::enum(CrmEntityType::class)],
            'name' => ['required', 'string', 'max:100'],
            'key' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('custom_field_definitions', 'key')->where('entity_type', $this->input('entity_type'))],
            'field_type' => ['required', Rule::enum(CustomFieldType::class)],
            'is_required' => ['sometimes', 'boolean'],
            'is_searchable' => ['sometimes', 'boolean'],
            'validation_rules' => ['nullable', 'array'],
            'options' => [
                Rule::requiredIf(fn () => in_array($this->input('field_type'), [CustomFieldType::Select->value, CustomFieldType::MultiSelect->value, 'select', 'multi_select'], true)),
                'array',
            ],
            'options.*.label' => ['required_with:options', 'string', 'max:100'],
            'options.*.value' => ['required_with:options', 'string', 'max:100'],
            'options.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
