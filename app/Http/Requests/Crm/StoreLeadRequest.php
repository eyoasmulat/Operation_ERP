<?php

namespace App\Http\Requests\Crm;

use App\Models\Lead;
use App\Services\Crm\CrmUnitResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Lead::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'entry_mode' => ['nullable', 'string', Rule::in(['new_person', 'existing_contact', 'existing_organization', 'existing_customer'])],
            'first_name' => ['required_without_all:contact_id,customer_id', 'nullable', 'string', 'max:255'],
            'last_name' => ['required_without_all:contact_id,customer_id', 'nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'title' => ['nullable', 'string', 'max:255'],
            'source_id' => ['nullable', 'integer', 'exists:lead_sources,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'organizational_unit_id' => [
                'nullable',
                'integer',
                'exists:organizational_units,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $existingLead = $this->route('lead');
                    $allowedIds = CrmUnitResolver::crmAccessibleUnitIds(
                        $existingLead instanceof Lead && $existingLead->organizational_unit_id
                            ? [(int) $existingLead->organizational_unit_id]
                            : [],
                    );
                    if (! in_array((int) $value, $allowedIds, true)) {
                        $fail('The selected team does not have access to CRM.');
                    }
                },
            ],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'link_contact_to_organization' => ['nullable', 'boolean'],
            'create_organization_now' => ['nullable', 'boolean'],
            'confirm_duplicate' => ['nullable', 'boolean'],
            'budget_min' => ['nullable', 'numeric', 'min:0'],
            'budget_max' => ['nullable', 'numeric', 'min:0', 'gte:budget_min'],
            'line_items' => ['nullable', 'array'],
            'line_items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'line_items.*.product_plan_id' => ['nullable', 'integer', 'exists:product_plans,id'],
            'line_items.*.description' => ['nullable', 'string', 'max:255'],
            'line_items.*.quantity' => ['nullable', 'numeric', 'min:0.01'],
            'line_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'line_items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v) {
            $entryMode = $this->input('entry_mode', 'new_person');

            // If entering via new_person mode explicitly, require at least email or phone
            if ($this->has('entry_mode') && $this->input('entry_mode') === 'new_person') {
                if (empty($this->input('email')) && empty($this->input('phone'))) {
                    $v->errors()->add('email', 'At least one of email or phone is required.');
                }
            }
        });
    }
}
