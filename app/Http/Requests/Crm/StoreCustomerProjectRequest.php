<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'project_id' => [
                'required',
                'integer',
                'exists:projects,id',
                Rule::unique('customer_project', 'project_id')->where('customer_id', $customer?->id),
            ],
        ];
    }
}
