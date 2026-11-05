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

    protected function prepareForValidation(): void
    {
        $isSelect = in_array($this->input('field_type'), [
            CustomFieldType::Select->value,
            CustomFieldType::MultiSelect->value,
            'select',
            'multi_select',
        ], true);

        if (! $isSelect) {
            $this->request->remove('options');
        } elseif ($this->has('options') && is_array($this->input('options'))) {
            $filtered = array_values(array_filter($this->input('options'), function ($opt) {
                if (! is_array($opt)) {
                    return false;
                }

                return trim((string) ($opt['label'] ?? '')) !== '' || trim((string) ($opt['value'] ?? '')) !== '';
            }));

            $this->merge(['options' => $filtered]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isSelect = in_array($this->input('field_type'), [
            CustomFieldType::Select->value,
            CustomFieldType::MultiSelect->value,
            'select',
            'multi_select',
        ], true);

        return [
            'entity_type' => ['required', Rule::enum(CrmEntityType::class)],
            'name' => ['required', 'string', 'max:100'],
            'key' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('custom_field_definitions', 'key')->where('entity_type', $this->input('entity_type'))],
            'field_type' => ['required', Rule::enum(CustomFieldType::class)],
            'is_required' => ['sometimes', 'boolean'],
            'is_searchable' => ['sometimes', 'boolean'],
            'validation_rules' => ['nullable', 'array'],
            'options' => [
                Rule::requiredIf($isSelect),
                'array',
            ],
            'options.*.label' => [Rule::requiredIf($isSelect), 'string', 'max:100'],
            'options.*.value' => [Rule::requiredIf($isSelect), 'string', 'max:100'],
            'options.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
