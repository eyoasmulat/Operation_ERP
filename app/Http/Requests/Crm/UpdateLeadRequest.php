<?php

namespace App\Http\Requests\Crm;

use App\Enums\LeadStatus;
use App\Models\Lookup;
use App\Services\Crm\LeadConversionService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateLeadRequest extends StoreLeadRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('lead')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $statusRule = Rule::enum(LeadStatus::class);
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('lead_statuses')) !== []) {
            $statusRule = Rule::in($codes);
        }

        return [
            ...parent::rules(),
            'status' => ['required', $statusRule],
            'owner_id' => [
                Rule::excludeIf(fn () => $this->input('assignment_mode') === 'automatic'),
                Rule::requiredIf(fn () => $this->input('assignment_mode') !== 'automatic'),
                'integer',
                'exists:users,id',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $status = $this->input('status');
            if ($status === LeadStatus::Qualified->value || $status === 'qualified') {
                $required = LeadConversionService::requiredQualificationFields();
                $lead = $this->route('lead');
                foreach ($required as $field) {
                    $val = $this->has($field) ? $this->input($field) : $lead?->{$field};
                    if (blank($val)) {
                        $label = ucfirst(str_replace('_', ' ', $field));
                        $v->errors()->add($field, "{$label} is required to qualify this lead.");
                    }
                }
            }
        });
    }
}
