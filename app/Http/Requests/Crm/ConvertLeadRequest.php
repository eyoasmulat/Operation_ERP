<?php

namespace App\Http\Requests\Crm;

use App\Enums\CustomerPartyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'create_customer' => filter_var($this->input('create_customer', true), FILTER_VALIDATE_BOOLEAN),
            'create_opportunity' => filter_var($this->input('create_opportunity', false), FILTER_VALIDATE_BOOLEAN),
            'confirm_create_organization' => filter_var($this->input('confirm_create_organization', false), FILTER_VALIDATE_BOOLEAN),
            'confirm_duplicate_contact' => filter_var($this->input('confirm_duplicate_contact', false), FILTER_VALIDATE_BOOLEAN),
            'use_existing_contact' => filter_var($this->input('use_existing_contact', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'party_type' => ['nullable', Rule::enum(CustomerPartyType::class)],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'title' => ['nullable', 'string', 'max:100'],
            'create_customer' => ['sometimes', 'boolean'],
            'create_opportunity' => ['sometimes', 'boolean'],
            'confirm_create_organization' => ['sometimes', 'boolean'],
            'confirm_duplicate_contact' => ['sometimes', 'boolean'],
            'use_existing_contact' => ['sometimes', 'boolean'],
            'opportunity_name' => ['nullable', 'string', 'max:255'],
            'estimated_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'pipeline_stage_id' => ['nullable', 'integer', 'exists:pipeline_stages,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
