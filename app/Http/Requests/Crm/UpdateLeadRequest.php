<?php

namespace App\Http\Requests\Crm;

use App\Enums\LeadStatus;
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
        return [
            ...parent::rules(),
            'status' => ['required', Rule::enum(LeadStatus::class)],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}
