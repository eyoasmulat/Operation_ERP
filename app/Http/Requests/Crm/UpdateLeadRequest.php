<?php

namespace App\Http\Requests\Crm;

use App\Enums\LeadStatus;
use App\Models\Lookup;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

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
            'owner_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}
