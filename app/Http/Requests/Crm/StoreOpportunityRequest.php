<?php

namespace App\Http\Requests\Crm;

use App\Enums\CustomerPartyType;
use App\Models\Customer;
use App\Models\Opportunity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Opportunity::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'customer_id' => [
                'nullable',
                'integer',
                // Only customers the user owns can be linked.
                Rule::exists('customers', 'id')->where('owner_id', $this->user()?->id),
            ],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'primary_contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'pipeline_stage_id' => ['nullable', 'integer', 'exists:pipeline_stages,id'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'estimated_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'probability' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'expected_close_date' => ['nullable', 'date'],
            'actual_close_date' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'line_items' => ['nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $customerId = $this->input('customer_id');
            $orgId = $this->input('organization_id');

            if ($customerId) {
                $customer = Customer::query()->find($customerId);
                if ($customer) {
                    $isOrgCustomer = $customer->party_type === CustomerPartyType::Organization || $customer->party_type === 'organization';

                    if ($isOrgCustomer) {
                        if ($orgId && (int) $orgId !== (int) $customer->organization_id) {
                            $v->errors()->add('organization_id', 'The opportunity organization must match the organizational customer.');
                        }
                    } else {
                        // Individual customer
                        if ($orgId !== null) {
                            $v->errors()->add('organization_id', 'An individual customer employer cannot be attached as the opportunity organization.');
                        }
                    }
                }
            }
        });
    }
}
