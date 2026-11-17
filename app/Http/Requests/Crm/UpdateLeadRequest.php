<?php

namespace App\Http\Requests\Crm;

use App\Enums\LeadStatus;
use App\Models\Lookup;
use App\Services\Crm\LeadConversionService;
use Illuminate\Support\Facades\DB;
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
        $statusValues = array_map(fn (LeadStatus $s) => $s->value, LeadStatus::cases());
        if (Schema::hasTable('statuses')) {
            $workflowStatuses = DB::table('statuses')
                ->where('type', 'lead')
                ->where('is_active', true)
                ->pluck('key')
                ->all();
            if ($workflowStatuses !== []) {
                $statusValues = array_unique(array_merge($statusValues, $workflowStatuses));
            }
        }
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('lead_statuses')) !== []) {
            $statusValues = array_unique(array_merge($statusValues, $codes));
        }

        return [
            ...parent::rules(),
            'status' => ['required', Rule::in($statusValues)],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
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
